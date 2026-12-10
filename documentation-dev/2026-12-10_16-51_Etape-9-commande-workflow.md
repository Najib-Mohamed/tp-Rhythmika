# Étape 9 — Commande et workflow `order_process`

- **Date** : 2026-12-10 16:51
- **Branche** : commande

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration, choix produit soumis à l'utilisateur (adresse, format de référence, vidage du panier, extras), plan d'implémentation dans le scratchpad, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| architecte | opus | ADR 0002, mise à jour du schéma (diagramme d'états, référence, compteur), plan d'implémentation et liste des tests |
| dev-symfony | sonnet | workflow, entités, `CheckoutService`, `OrderReferenceGenerator`, garde, voter, contrôleur, récapitulatif, 3 fichiers de tests unitaires |
| migrations | sonnet | migration `Version20261210150223`, appliquée en dev et en test, réversible |
| testeur | sonnet | fixtures via le workflow, 42 tests (unitaires, intégration, fonctionnels) |
| dev-symfony (reprise) | sonnet | CSRF du checkout : jeton invalide → flash et retour au panier (au lieu d'une redirection vers `/connexion`) |
| verificateur | haiku | verdict OK |

**Échecs et reprises** : le `testeur` a constaté que `#[IsCsrfTokenValid]` lève `InvalidCsrfTokenException` (qui étend `AuthenticationException`), ce qui renvoyait un utilisateur connecté vers `/connexion`. `dev-symfony` a été repris pour remplacer l'attribut par une vérification explicite, et a adapté les 2 tests concernés.

## Choix de l'utilisateur

- Pas d'adresse de livraison pour l'instant.
- Référence au format `RHY-AAAA-NNNNNN`.
- Panier vidé entièrement après le paiement (étape 10).
- Page « Mes commandes » plus tard.
- Pas d'annulation automatique des commandes non payées.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0002-commande-et-workflow.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `config/packages/workflow.yaml` — modifié
- `config/packages/security.yaml` — modifié (`^/commande` → ROLE_USER)
- `src/Entity/Order.php` — modifié (`reference`, `assignReference`, `getItemCount`)
- `src/Entity/OrderReferenceCounter.php` — créé
- `src/Repository/OrderRepository.php` — modifié (`findPendingPaymentFor`)
- `src/Exception/CheckoutException.php` — créé
- `src/Service/OrderReferenceGenerator.php` — créé
- `src/Service/CheckoutService.php` — créé
- `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` — créé
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Controller/OrderController.php` — créé
- `templates/order/show.html.twig` — créé
- `templates/components/CartLiveComponent.html.twig` — modifié (formulaire « Commander » avec CSRF)
- `migrations/Version20261210150223.php` — créé
- `src/Factory/OrderFactory.php` — modifié
- `src/Story/AppStory.php` — modifié (commandes de démo via le workflow)
- `tests/Unit/Entity/OrderReferenceTest.php` — créé
- `tests/Unit/Service/OrderReferenceGeneratorTest.php` — créé
- `tests/Unit/EventSubscriber/OrderWorkflowGuardSubscriberTest.php` — créé
- `tests/Unit/Security/OrderVoterTest.php` — créé
- `tests/Unit/Architecture/AucunStatutDirectTest.php` — créé
- `tests/Integration/IntegrationTestCase.php` — créé
- `tests/Integration/Workflow/OrderProcessWorkflowTest.php` — créé
- `tests/Integration/Service/OrderReferenceGeneratorIntegrationTest.php` — créé
- `tests/Integration/Service/CheckoutServiceTest.php` — créé
- `tests/Functional/CommandeTest.php` — créé
- `PLAN.md` — modifié (étape 9 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Workflow `order_process`** : `state_machine` à 6 places et 5 transitions (`checkout`, `pay`, `ship`, `cancel`, `refund`), marking store `method` sur la BackedEnum. La garde `checkout` refuse une commande vide, à 0 € ou sans référence.
- **Checkout** :
  - `CheckoutService::placeOrder()` s'exécute dans une transaction et refuse le panier s'il a été ajusté entre-temps ;
  - une commande `pending_payment` identique est réutilisée ; sinon l'ancienne est annulée et une nouvelle est créée ;
  - snapshot des lignes via `Order::addItem()` ;
  - le panier n'est pas vidé.
- **Référence `RHY-AAAA-NNNNNN`** : compteur annuel `order_reference_counter`, incrémenté par un upsert atomique dans la transaction. Dérogation UUID documentée.
- **Sécurité** :
  - `OrderVoter` (VIEW propriétaire ou admin, PAY propriétaire en `pending_payment`) ;
  - `^/commande` réservé à ROLE_USER ;
  - CSRF sur le checkout, un jeton invalide renvoyant au panier avec un message.
- **Récapitulatif** `/commande/{uuid}` d'après la maquette, construit uniquement à partir du snapshot. Le bouton « Payer » reste désactivé jusqu'à l'étape 10.
- **Démo** : commandes en `cart`, `pending_payment` et `cancelled`, toutes passées par le workflow.

## Raison

L'étape 9 de `PLAN.md` constitue le module Commande du cahier des charges (transaction, snapshot `OrderItem`, statuts uniquement par transitions — CLAUDE.md §4.3).

## Vérification

`verificateur` : **OK**
- `tailwind:build`, lint:container, lint:twig (26 fichiers) et lint:yaml OK ;
- `schema:validate` OK, aucune migration en attente ;
- `workflow:dump` : 6 états et 5 transitions ;
- fixtures OK ;
- PHPUnit : 189 tests, 463 assertions, sans dépréciation ;
- aucun `setStatus`, `setMarking` uniquement déclaré dans `Order` ;
- aucun float, `fetch(`, `onclick=` ou `|raw` ;
- HTTP conformes.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » réécrit (étape 9, points d'accroche de l'étape 10) ;
- « Décisions » : ADR 0002 et choix de l'utilisateur ;
- « Points ouverts » : email asynchrone à trancher à l'étape 10.

## Message de commit proposé

```
feat: commande et workflow order_process (checkout, référence RHY, récapitulatif, voter) et tests (étape 9)

- ADR 0002, migration Version20261210150223
- CheckoutService transactionnel, OrderReferenceGenerator, garde checkout, OrderVoter
- fixtures de démo via le workflow, 49 nouveaux tests (189 au total)
```
