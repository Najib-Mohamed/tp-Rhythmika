# Architecture — vue d'ensemble

Boutique factice d'instruments de **percussions** (public : passionnés et débutants), construite avec Symfony 7.4 LTS, PHP 8.5, MariaDB 11.4.
Retour : [README](../../README.md) · [Schéma de base](database-schema.md) · [Stack Docker](../devops/docker-setup.md)

Décisions structurantes : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md) et [ADR 0002 — Commande et workflow `order_process`](decisions/0002-commande-et-workflow.md).

---

## 1. Périmètre et état

| Étape (`PLAN.md`) | Contenu | État |
|---|---|---|
| 1–3 | Stack Docker, squelette, bundles | fait |
| 4–5 | Modèle de données, fixtures Foundry | fait |
| 6 | Catalogue public | fait |
| 7 | Authentification | fait (audit sécurité) |
| 8 | Panier (Live Components) | fait |
| 9 | Commande et workflow | fait (ADR 0002) |
| 10 | Paiement factice | fait (audit sécurité) |
| 11 | Back-office EasyAdmin | fait |
| 12 | Documentation, qualité, sécurité | en cours |
| 13 | CI et préproduction | à faire |

Hors périmètre actuel : expédition réelle, remboursement effectif, passerelle de paiement réelle, adresse de livraison, traduction du contenu.

---

## 2. Couches

```mermaid
flowchart LR
    Client[Navigateur<br/>Twig, Turbo, Stimulus, Live] --> Nginx
    Nginx --> FPM[php-fpm<br/>front controller]
    FPM --> Ctrl[Contrôleurs maigres<br/>src/Controller]
    FPM --> Live[Live Components<br/>src/Twig/Components]
    Ctrl --> Svc[Services<br/>src/Service]
    Live --> Svc
    Svc --> Repo[Repositories<br/>src/Repository]
    Svc --> WF[Workflow order_process]
    WF --> Sub[EventSubscribers<br/>src/EventSubscriber]
    Svc --> Pay[PaymentGatewayInterface<br/>src/Payment]
    Repo --> Ent[Entités et enums<br/>src/Entity, src/Enum]
    Ent --> DB[(MariaDB)]
    Sub --> Mail[Email<br/>Mailpit]
```

| Couche | Répertoire | Règle |
|---|---|---|
| Contrôleurs | `src/Controller/` (+ `Admin/`) | Maigres : validation, délégation, réponse. Pas de requête Doctrine complexe. |
| Live Components | `src/Twig/Components/` | Panier : `#[AsLiveComponent]`, aucun `fetch()` manuel. |
| DTO | `src/Dto/` | `CatalogFilter` (filtres), `RegistrationData` (inscription), `CartLine` (ligne de panier), `FeaturedCategory`. |
| Services | `src/Service/`, `src/Service/Admin/` | Logique métier : panier, commande, paiement, catalogue, références, emails. |
| Repositories | `src/Repository/` | Requêtes ; verrous `PESSIMISTIC_WRITE` sur commandes et produits. |
| Entités | `src/Entity/` | Invariants (`Product::decrementStock`, `Order::addItem`…). Statut via le workflow uniquement. |
| Workflow et gardes | `config/packages/workflow.yaml`, `src/EventSubscriber/` | Transitions et gardes en PHP, effets de bord en subscribers. |
| Paiement | `src/Payment/` | Interface `PaymentGatewayInterface` ; seule implémentation : `FakePaymentGateway`. |
| Sécurité | `src/Security/Voter/` | `OrderVoter` (`ORDER_VIEW`, `ORDER_PAY`). |
| Exceptions | `src/Exception/` | Erreurs métier typées (panier, stock, paiement, transition). |
| Données de démo | `src/Factory/`, `src/Story/`, `src/DataFixtures/` | Foundry, environnements `dev` et `test` uniquement. |

Conventions : `declare(strict_types=1);` partout, promotion des propriétés en constructeur (`private readonly`), montants en centimes `int`, UUIDv7 dans les URL publiques.

---

## 3. Modèle de données

Entités : `User`, `Category`, `Product`, `Order` (table `orders`), `OrderItem` (snapshot immuable), plus la table technique `order_reference_counter`. Détail, types, index et contraintes : [database-schema.md](database-schema.md).

Points clés :

- UUIDv7 (`BINARY(16)`) pour toutes les entités, sauf le compteur de références (clé = année, ADR 0002).
- Prix et totaux en centimes (`INT UNSIGNED`) ; aucun `float`.
- `imageFilename` en `VARCHAR(255)` ; fichiers dans `public/uploads/products/` (VichUploader).
- `OrderItem` copie `productName`, `productImage` et `unitPriceInCents` ; `readOnly`, sans setter.
- Le statut n'est jamais écrit directement : seul le workflow le modifie.

---

## 4. Catalogue (public)

| Route | Nom | Rôle |
|---|---|---|
| `/` | `app_home` | Accueil : catégories mises en avant, sélection débutants, derniers produits |
| `/produits` | `app_catalog` | Liste paginée ; filtres `categorie`, `niveau`, `prixMax` (`CatalogFilter`) |
| `/categorie/{slug}` | `app_category_show` | Redirection 301 vers `/produits?categorie=…` |
| `/produit/{id}` | `app_product_show` | Fiche produit, `id` = UUID |

`CatalogService` est la façade de lecture : seuls les produits actifs sont exposés. Les miniatures passent par LiipImagine (`product_thumb`, `product_card`, `product_large`) ; les originaux sont servis par Nginx.

---

## 5. Authentification

| Route | Nom | Rôle |
|---|---|---|
| `/connexion` | `app_login` | `form_login`, CSRF, limiteur 5 tentatives par minute (`login_throttling`) |
| `/deconnexion` | `app_logout` | POST + CSRF |
| `/inscription` | `app_register` | DTO `RegistrationData`, `UserRegistration` ; rôle `ROLE_USER` imposé ; connexion automatique ; limiteur 5 inscriptions par heure et par IP |
| `/compte` | `app_account` | Compte et « Mes commandes » (`ROLE_USER`) |

- Mot de passe : haché (`auto`), contrôle `NotCompromisedPassword` dans le DTO d'inscription.
- Hiérarchie : `ROLE_ADMIN` inclut `ROLE_USER`.
- Locale par défaut `fr`.
- Contrôle d'accès dans `config/packages/security.yaml` (`access_control`) : `^/admin` (ROLE_ADMIN), `^/compte`, `^/commande` et `^/paiement` (ROLE_USER).

---

## 6. Panier

`App\Service\CartService` stocke dans la session (`cart`) des paires `[uuid produit => quantité]`. Aucun prix n'est stocké : il est relu en base à chaque calcul.

- Quantité plafonnée à `min(stock, 99)` (`MAX_QUANTITY` = 99).
- À chaque lecture (`getLines()`), les produits inactifs, supprimés ou en rupture sont retirés, et les quantités ramenées au stock disponible.
- Lecture des produits en une requête (`findActiveByUuids`).

Composants Live :

| Composant | Rôle |
|---|---|
| `AddToCartButtonComponent` | Bouton « Ajouter », quantité sur la fiche produit |
| `CartLiveComponent` | Contenu du panier : quantités, suppression, sous-total |
| `CartCounter` | Badge du header (desktop et mobile), rafraîchi par l'événement Live `cart:updated` |
| `CartPreview` | Modale du panier ouverte depuis le header |

Un événement navigateur `cart:notify` déclenche le toast (contrôleur Stimulus `cart-toast`). Page `/panier` : `app_cart`.

---

## 7. Commande et workflow `order_process`

Décision détaillée : [ADR 0002](decisions/0002-commande-et-workflow.md).

### 7.1 Cycle de vie

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    pending_payment --> paid : pay
    paid --> shipped : ship
    cart --> cancelled : cancel
    pending_payment --> cancelled : cancel
    paid --> refunded : refund
    shipped --> refunded : refund
    cancelled --> [*]
    refunded --> [*]
```

Configuration : `config/packages/workflow.yaml` (`state_machine`, `marking_store` de type `method` sur la propriété `marking`, `initial_marking: cart`, `audit_trail` en debug). Vérification : `docker compose exec php php bin/console workflow:dump order_process`.

### 7.2 Gardes

Écrites en PHP dans `OrderWorkflowGuardSubscriber` (`TransitionBlocker` explicites) :

- `checkout` : au moins une ligne, total > 0, référence présente ;
- `pay` : stock suffisant pour chaque ligne, produit encore présent (codes `insufficient_stock`, `product_removed`, `order_already_paid`) ;
- `cancel` : refusé sur une commande déjà payée (une commande payée se rembourse).

### 7.3 Création de la commande

`App\Service\CheckoutService::placeOrder()`, appelé par `POST /commande` (`app_checkout`, `ROLE_USER`, CSRF) :

1. Refus si le panier est vide ou a été ajusté depuis l'affichage (`CheckoutException`, retour au panier avec un message).
2. Dans une transaction :
   - réutilisation d'une commande `pending_payment` au contenu identique ;
   - sinon annulation des commandes `pending_payment` précédentes (`reason: superseded`) ;
   - création de la commande, référence `RHY-AAAA-NNNNNN` (`OrderReferenceGenerator`, compteur annuel `order_reference_counter`), snapshot des lignes, transition `checkout`.
3. Redirection 303 vers le récapitulatif `app_order_show` (`/commande/{id}`, UUID).

Le panier n'est pas vidé à ce stade.

### 7.4 Paiement

Voir section 8. L'effet de la transition `pay` est assuré par `OrderPaymentSubscriber` :

- `transition.pay` : enregistrement de la référence de paiement et de `paidAt` ;
- `completed.pay` : décrément du stock (`Product::decrementStock`) et mise en file de l'email de confirmation.

### 7.5 Vues

| Route | Nom | Accès |
|---|---|---|
| `/commande/{id}` | `app_order_show` | `ORDER_VIEW` (propriétaire ou admin) |
| `/commande/{id}/confirmation` | `app_order_confirmation` | `ORDER_VIEW` ; redirige vers `app_order_show` si la commande n'est pas `paid` |

---

## 8. Paiement factice

Principe : la logique de paiement est isolée derrière `PaymentGatewayInterface` (méthodes `initiate(Order): string` et `capture(Order): string`). Le contrôleur et le service ne connaissent que l'interface.

| Élément | Fichier |
|---|---|
| Interface | `src/Payment/PaymentGatewayInterface.php` |
| Implémentation factice | `src/Payment/FakePaymentGateway.php` (câblage par autowiring, une seule implémentation) |
| Issues | `src/Payment/PaymentOutcome.php` : `succes`, `echec`, `abandon` |
| Page de simulation | `FakePaymentController` : GET `/paiement/{id}` (`app_payment`), POST `/paiement/{id}/{outcome}` (`app_payment_process`) |
| Orchestration | `src/Service/PaymentService.php` |

Déroulement de `PaymentService::handle()` :

- **Succès** : transaction avec verrou `PESSIMISTIC_WRITE` sur la commande puis sur les produits (triés par id) ; contrôle du statut ; transition `pay` ; après le COMMIT, vidage du panier et envoi de l'email.
- **Échec** : message flash, retour à la page de paiement.
- **Abandon** : transition `cancel` (`reason: abandoned`), retour au panier.

Les actions sont protégées par un jeton CSRF par commande et par issue, vérifié explicitement. La route renvoie 404 si la passerelle active n'est pas la factice.

Pour une passerelle réelle (Stripe, composant `Webhook`) : `pay` ne devra plus être déclenché par le navigateur mais par un webhook signé et idempotent, et les routes factices retirées (points ouverts de `.claude/MEMORY.md`).

---

## 9. Emails

- Email de confirmation de commande : templates `templates/emails/order_confirmation.html.twig` (et `.txt.twig`).
- `OrderConfirmationMailer` met la commande en file après la transition `pay` ; `PaymentService` envoie après le COMMIT.
- `SendEmailMessage` est routé en `sync` (`config/packages/messenger.yaml`). Expéditeur : `MAILER_FROM`. Capture : Mailpit.

---

## 10. Back-office EasyAdmin

Accès : `/admin` (route `admin`), réservé à `ROLE_ADMIN` par `access_control` **et** par `#[IsGranted('ROLE_ADMIN')]` sur le tableau de bord et chaque CRUD.

| Section | CRUD | Particularités |
|---|---|---|
| Catalogue | Catégories | Suppression refusée (flash) tant qu'un produit y est rattaché (`CategoryDeletionGuardSubscriber`) |
| Catalogue | Produits | Prix saisi en euros, stocké en centimes ; image via VichUploader ; stock éditable (`Product::setStock`, positif ou nul) ; pas de création sans catégorie |
| Ventes | Commandes | Lecture seule ; tri par date décroissante ; filtre par statut ; boutons de transition affichés seulement si autorisés |
| Clients | Utilisateurs | Pas de création ni de suppression, pas de mot de passe ; rôles limités à `ROLE_ADMIN` ; un admin ne peut pas retirer son propre rôle |

Transitions depuis l'admin (`App\Service\Admin\OrderAdminTransitioner`) :

- liste blanche : `ship`, `cancel`, `refund` ; `checkout` et `pay` restent réservés au parcours client ;
- POST avec jeton CSRF, transaction, verrou `PESSIMISTIC_WRITE` sur la commande, `can()` revérifié sous verrou ;
- `apply()` avec le contexte `source = admin` ;
- le remboursement **ne remet pas le stock** en place.

Routes générées : le routeur liste aussi les actions désactivées (`admin_order_new`, `admin_product_delete`…). Les actions sont retirées dans `configureActions()` ; le comportement HTTP de ces routes n'est pas documenté ici. Le kit UI EasyAdmin (`admin_ea_ui_kit_*`) apparaît en dev : à vérifier en production.

---

## 11. Sécurité

| Mesure | Où |
|---|---|
| CSRF sur tous les formulaires | Symfony CSRF (`form_login`, logout), jetons manuels pour checkout et paiement, jetons admin pour les transitions |
| Mots de passe | Hachage `auto`, `NotCompromisedPassword` |
| Rôles et accès | `access_control`, `#[IsGranted]`, `OrderVoter` |
| Limiteurs | Connexion (5/min), inscription (5/h par IP), `symfony/lock` (`flock` en dev) |
| Identifiants publics | UUIDv7 dans les URL, contraintes `Requirement::UUID` |
| Montants | `int` en centimes, jamais de `float` |
| Requêtes Live | Protection des requêtes Live, testée unitairement (`tests/Unit/Live/ProtectionRequeteLiveTest.php`) |
| Snapshot | Données de commande figées, `OrderItem` immuable |

Audits réalisés : étape 7 et étape 10 (`auditeur-securite`), sans faille critique. Points restants : en-têtes HTTP et CSP, `trusted_proxies`, secrets de production, données de démo absentes en préproduction, `data_root` de LiipImagine limité aux uploads (voir `.claude/MEMORY.md`, section « À faire »).

---

## 12. Tests

Organisation (`tests/`, configuration `phpunit.dist.xml` : toute la suite `tests/`, couverture de `src/`) :

| Dossier | Contenu |
|---|---|
| `tests/Unit/` | Entités, enums, DTO, services, voter, subscribers, contrôleur de paiement, protection Live, test d'architecture (`AucunStatutDirectTest` : aucun `setMarking` hors workflow) |
| `tests/Integration/` | Services avec base réelle (`IntegrationTestCase`), workflow `order_process`, transitions admin, paiement, références |
| `tests/Functional/` | Parcours HTTP : catalogue, authentification, panier, composants, commande, paiement factice, back-office |

Lancer :

```bash
docker compose exec php php bin/phpunit                                  # suite complète
docker compose exec php php bin/phpunit tests/Unit/Service/CartServiceTest.php
docker compose exec php php bin/phpunit --filter nomDuTest
```

Dernier relevé (étape 11, 2026-12-14) : 286 tests, 806 assertions, aucun échec. La suite complète dure plusieurs dizaines de minutes sous `/mnt/c`. Ne jamais lancer deux PHPUnit en même temps (réinitialisation de la base).

---

## 13. Décisions et points ouverts

- ADR : [0001 — Modèle de données](decisions/0001-modele-de-donnees.md), [0002 — Commande et workflow](decisions/0002-commande-et-workflow.md).
- Points non tranchés : adresse de livraison (reportée), traduction du contenu (anglais, néerlandais ; arabe à confirmer), vérification d'email à l'inscription, anonymisation RGPD.
- Préproduction (étape 13) : CI GitHub Actions et VPS, voir `docs/devops/` (à rédiger).
