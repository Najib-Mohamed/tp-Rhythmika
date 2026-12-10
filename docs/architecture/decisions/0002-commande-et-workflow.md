# ADR 0002 — Commande et workflow `order_process`

- **Date :** 2026-12-10
- **Statut :** accepté
- **Étape :** 9 de `PLAN.md` (anticipe l'étape 10, paiement factice)
- **Références :** `CLAUDE.md` §4.1, §4.3, §4.4, §5 ; [ADR 0001](0001-modele-de-donnees.md) ; [`database-schema.md`](../database-schema.md)

## Contexte

Le cahier des charges impose :

- une commande créée depuis le panier, dans une transaction, avec des lignes figées (snapshot `OrderItem`) ;
- une `state_machine` nommée `order_process`, portée par l'enum `App\Enum\OrderStatus`, avec les états `cart`, `pending_payment`, `paid`, `shipped`, `cancelled` et `refunded` ;
- aucun changement de statut hors transitions (`setStatus()` interdit) ;
- une transition `pay`, dont l'événement `workflow.order_process.completed.pay` déclenche à l'étape 10 la décrémentation du stock et l'email de confirmation ;
- un paiement factice à 3 issues (succès → `pay`, échec → retour au checkout avec un message flash, abandon → `cancelled`), derrière `PaymentGatewayInterface`.

L'existant :

- `Order` expose `getMarking()` et `setMarking(OrderStatus, array)`, réservés au workflow. `addItem()` n'est autorisé qu'à l'état `cart` et cumule `totalInCents` ;
- `OrderItem::snapshot()` est immuable (`readOnly`) ;
- le panier est en session (`[uuid => quantité]`). `CartService::getLines()` relit les produits, **retire en silence** ceux qui sont devenus indisponibles et **ramène** les quantités au stock disponible.

Les maquettes :

- `rhythmika_r_capitulatif_commande` (« Étape 1 sur 2 ») : ne contient **pas d'adresse**. Le lien « Payer » pointe déjà vers une commande identifiée (`/paiement/cmd-8492`). L'en-tête affiche encore « Panier (2) » ;
- `rhythmika_paiement_paiement` (« Étape 2 sur 2 · Commande #RHY-2026-8492 ») et `rhythmika_confirmation_confirmation` (« Numéro de commande : #RHY-2026-8492 », « Panier (0) ») : affichent une **référence lisible**.

Vérification dans `vendor/` : Workflow 7.4 accepte une BackedEnum dans `MethodMarkingStore` (changelog 7.4).

- En lecture, `getMarking()` renvoie l'enum et le store la convertit en `->value`.
- En écriture, le type du premier paramètre de `setMarking()` est détecté par réflexion, et le store appelle `OrderStatus::from()`.

La configuration accepte des noms de places en chaînes ; l'autowiring nomme le service `WorkflowInterface $orderProcessStateMachine` ou `#[Target('order_process')]`. DBAL 4 ne gère pas les `SEQUENCE` sur MariaDB.

## Décision

### 1. Workflow `order_process`

Configuration du workflow :

- `type: state_machine`, `supports: App\Entity\Order` ;
- `marking_store: { type: method, property: marking }`, `initial_marking: cart` ;
- places déclarées en chaînes, identiques aux valeurs de `OrderStatus`. Un test vérifie leur cohérence.

| Transition | De | Vers | Utilisée par |
|---|---|---|---|
| `checkout` | `cart` | `pending_payment` | `CheckoutService` (étape 9) |
| `pay` | `pending_payment` | `paid` | paiement réussi (étape 10) |
| `ship` | `paid` | `shipped` | back-office (étape 11) |
| `cancel` | `cart`, `pending_payment` | `cancelled` | abandon de paiement (étape 10), commande remplacée (étape 9), back-office |
| `refund` | `paid`, `shipped` | `refunded` | back-office (étape 11) |

Règles :

- une commande payée ne s'annule pas : elle se rembourse ;
- `cancelled` et `refunded` sont des états finaux ;
- chaque transition porte une métadonnée `title` en français (boutons EasyAdmin, `workflow:dump`).

Les **gardes** sont écrites en PHP, dans un subscriber `workflow.order_process.guard.<transition>` (pas d'expression YAML), pour être testables et produire des `TransitionBlocker` explicites. La garde de `checkout` refuse :

- une commande sans ligne ;
- un total nul ;
- une commande sans référence.

La garde de `pay` (étape 10) contrôlera le stock.

Le statut ne change **que** par `WorkflowInterface::apply()`. Un test d'architecture interdit tout appel à `setMarking(` dans `src/`.

### 2. Création de la commande (checkout)

Une commande est créée au **clic sur « Commander »** : POST `/commande`, réservé à `ROLE_USER`, protégé par CSRF. C'est le service `App\Service\CheckoutService::placeOrder(User): Order` qui s'en charge (nom distinct de la factory Foundry `App\Factory\OrderFactory`).

1. Le panier est vide : `CheckoutException`.
2. `CartService::getLines()` est comparé aux quantités brutes de la session. Si le panier a été ajusté (produit retiré ou quantité réduite), le service lève une `CheckoutException` et l'utilisateur revient au panier corrigé, avec un message flash. **Aucune commande n'est créée sur un panier que le client n'a pas vu.**
3. Dans `EntityManagerInterface::wrapInTransaction()` :
   - **réutilisation** : si le client a une commande `pending_payment` au contenu identique (mêmes produits, quantités et prix unitaires actuels), elle est renvoyée telle quelle (double clic, retour arrière) ;
   - sinon, ses commandes `pending_payment` sont **annulées** (transition `cancel`, contexte `reason: superseded`). Un client a donc au plus une commande en attente de paiement ;
   - `new Order($customer)` → `assignReference()` → `addItem()` pour chaque ligne (snapshot) → `apply('checkout')` → `persist()`.

   La commande n'est jamais persistée à l'état `cart` : cet état n'existe que dans la transaction. Il est conservé pour respecter le cahier des charges, et sert aussi aux fixtures.
4. **Le panier n'est pas vidé au checkout**, mais après le paiement réussi (étape 10), comme sur la maquette : « Panier (2) » au récapitulatif, « Panier (0) » à la confirmation.

   Pendant qu'une commande est en `pending_payment`, l'utilisateur peut donc revenir au panier, le modifier et recommander. L'ancienne commande est alors remplacée (point 3).

### 3. Stock et concurrence

- **Au checkout :** la disponibilité est vérifiée, mais rien n'est réservé ni verrouillé. Aucun verrou, car le stock n'y est pas modifié et un verrou n'apporterait rien.
- **Au paiement (étape 10) : verrou pessimiste.** Dans la transaction de paiement, les produits de la commande sont relus avec `PESSIMISTIC_WRITE` (`SELECT … FOR UPDATE`), triés par identifiant pour éviter les interblocages. La garde de `pay` refuse la transition si le stock est insuffisant, puis le subscriber de `completed.pay` décrémente le stock sous ce verrou.
- **Commandes `pending_payment` abandonnées :** elles ne réservent aucun stock et sont donc sans danger. Elles sont annulées par le checkout suivant du client ; une commande console de nettoyage (annulation via le workflow au-delà de 24 h) est facultative.

### 4. Référence lisible `RHY-AAAA-NNNNNN`

- Elle est nécessaire : la maquette de paiement, la confirmation et l'email l'affichent.
- Nouvelle colonne `orders.reference` `VARCHAR(20)`, nullable (les commandes `cart` n'en ont pas), avec l'index unique `uniq_order_reference`.
- Le numéro est fourni par une table compteur `order_reference_counter` (`year` `SMALLINT UNSIGNED` PK, `last_value` `INT UNSIGNED`), incrémentée **dans la transaction du checkout** par un upsert atomique :

  ```sql
  INSERT INTO order_reference_counter (year, last_value) VALUES (:year, 1)
      ON DUPLICATE KEY UPDATE last_value = last_value + 1;
  SELECT last_value FROM order_reference_counter WHERE year = :year;
  ```

  - La ligne de l'année reste verrouillée jusqu'au commit : il n'y a pas de condition de concurrence.
  - Un rollback rend le numéro : la numérotation est sans trou.
  - Le compteur repart de 1 chaque année. Le service `App\Service\OrderReferenceGenerator` s'en charge.
- La table est mappée par une entité technique `App\Entity\OrderReferenceCounter`, pour que `make:migration` ne la supprime pas. **Dérogation assumée à l'UUIDv7** de l'ADR 0001 : la clé est l'année, la table n'est jamais exposée et ne figure dans aucune URL.

### 5. Adresse de livraison

**Reportée.** Ni la maquette ni le cahier des charges n'en demandent, et l'expédition est simulée. Si l'utilisateur la veut, elle sera modélisée en `#[ORM\Embedded]` `ShippingAddress` (snapshot sur `Order`, préremplie depuis le profil) dans une ADR ultérieure.

### 6. Routes et sécurité

- `POST /commande` (`app_checkout`) :
  - `#[IsGranted('ROLE_USER')]` et `#[IsCsrfTokenValid('checkout', tokenKey: '_csrf_token')]` (jeton lié à la session) ;
  - en cas de succès, redirection **303** (exigée par Turbo) vers le récapitulatif ;
  - en cas d'échec, redirection 303 vers `/panier` avec un message flash.
- `GET /commande/{id}` (`app_order_show`, `Requirement::UUID`) : récapitulatif, « Étape 1 sur 2 », protégé par `#[IsGranted(OrderVoter::VIEW, 'order')]`.
- `access_control` : ajout de `^/commande` → `ROLE_USER` (défense en profondeur).
- `App\Security\Voter\OrderVoter` :
  - `ORDER_VIEW` : le propriétaire ou `ROLE_ADMIN` ;
  - `ORDER_PAY` : le propriétaire, si la commande est `pending_payment`. Préparé pour l'étape 10.
  - Un refus renvoie un 403. Les UUIDv7 ne se devinent pas.
- **Points d'accroche pour l'étape 10** :
  - `GET /paiement/{id}`, autorisé par `ORDER_PAY` ;
  - `GET /commande/{id}/confirmation` ;
  - « Échec » ramène à `app_order_show`, qui fait office de « checkout » ;
  - « Abandon » applique `cancel` et ramène au panier, resté intact ;
  - « Succès » appelle un service de paiement qui verrouille les produits, applique `pay` avec `['payment_reference' => …]` en contexte et enregistre `paymentReference` et `paidAt` par une méthode métier `Order::recordPayment()`, sur l'événement `transition.pay`. Le panier est vidé ensuite.

## Alternatives écartées

- **Récapitulatif calculé depuis le panier, commande créée au clic sur « Payer »** : le prix affiché pourrait différer du prix figé. La maquette identifie déjà la commande au récapitulatif. Après un échec de paiement, il faudrait aussi recréer une commande au lieu de réessayer la même.
- **Commande persistée à l'état `cart`, synchronisée avec la session** : le cahier des charges impose un panier en session ; deux sources de vérité.
- **Une nouvelle commande à chaque checkout, sans réutilisation ni annulation** : doublons `pending_payment` au moindre double clic ou retour arrière.
- **Vider le panier au checkout** : un échec ou un abandon de paiement ferait perdre le panier ; contraire à la maquette.
- **Réserver le stock au checkout** : il faudrait libérer les réservations des commandes abandonnées (tâche planifiée) ; c'est hors du périmètre d'un bac à sable.
- **Verrou optimiste `#[ORM\Version]` sur `Product`** : conflits avec les modifications du back-office, et il faudrait une logique de nouvel essai.
- **Gardes en expression YAML** : nécessitent `expression-language`, sont moins lisibles et moins testables, et produisent des messages de blocage génériques.
- **Référence aléatoire (fragment d'UUID, code base 32)** : pas de numérotation lisible et collisions à rattraper. **`SEQUENCE` MariaDB** : non gérée par DBAL 4, invisible pour les migrations. **`MAX(numero) + 1 … FOR UPDATE`** : les verrous de plage (gap locks) d'InnoDB provoquent des interblocages entre checkouts simultanés.
- **`cancel` depuis `paid`** : une commande encaissée doit passer par `refund`, pour la traçabilité.
- **Voter renvoyant un 404 aux non-propriétaires** : il faudrait gérer l'exception soi-même, pour un gain nul puisque les UUIDv7 ne se devinent pas.

## Conséquences

- **Migration :**
  - ajout de `orders.reference` et de son index unique ;
  - création de `order_reference_counter`.

  Les commandes de démo existantes (`cart`) restent sans référence.
- **Fixtures :** la story devra faire passer ses commandes par le workflow (référence, `checkout`, et éventuellement `pay` ou `ship`) pour alimenter le back-office. C'est le rôle du `testeur`.
- **`OrderItem.productImage`** : Vich supprime le fichier quand un produit est supprimé. La miniature d'une ancienne commande doit donc retomber sur l'image par défaut (partiel `product_image`) ; à vérifier à l'étape 11.
- **Email de l'étape 10** : `SendEmailMessage` est routé vers le transport `async` Doctrine, et aucun worker ne tourne. Sans décision, l'email n'arrivera pas dans Mailpit. À trancher à l'étape 10 : routage `sync`, ou worker `messenger:consume`.
- **Points ouverts :**
  - adresse de livraison (point 5) ;
  - nettoyage des commandes `pending_payment` abandonnées (facultatif) ;
  - page « Mes commandes » dans `/compte`.
