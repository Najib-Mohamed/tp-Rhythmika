# Étape 10 — Paiement factice

- **Date** : 2026-12-10 19:05
- **Branche** : paiement-factice

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, choix de l'envoi d'email avec l'utilisateur (synchrone), rédaction de la fiche, PLAN.md et MEMORY.md |
| dev-symfony | sonnet (Sonnet 5.5) | passerelle factice, `PaymentService`, `FakePaymentController`, subscribers `transition.pay` / `completed.pay`, garde `pay`, email, page de confirmation, bouton « Payer », « Mes commandes » ; OK |
| testeur | sonnet (Sonnet 5.5) | 46 tests (unitaires, intégration, fonctionnels) ; adaptation de `OrderProcessWorkflowTest` (contexte `payment_reference`) ; aucun bug applicatif |
| auditeur-securite | opus (Opus 5.5) | audit en lecture seule, en parallèle du testeur : 0 critique, 0 haute, 4 moyennes (M1 à M4), 4 basses, 5 infos ; `composer audit` sans alerte |
| dev-symfony | sonnet (Sonnet 5.5) | correctifs M1, M2, M3 (volet sandbox), B1, B2 et leurs tests ; OK |
| verificateur | haiku (Haiku 5.5) | suite complète 245 tests / 703 assertions, lints, schéma, workflow, fixtures, routes, routage messenger ; verdict OK |

**Échecs et reprises** :
- Premier passage complet du testeur : 3 erreurs dans `OrderProcessWorkflowTest`. La transition `pay` exige désormais le contexte `payment_reference`, il fallait donc adapter l'aide de test, pas le code.
- Correctifs d'audit : 1 test rouge écrit par `dev-symfony` dans `PaymentServiceTest`, corrigé par lui-même.

## Fichier(s) modifié(s)

- `src/Payment/PaymentGatewayInterface.php` — créé
- `src/Payment/FakePaymentGateway.php` — créé
- `src/Payment/PaymentOutcome.php` — créé
- `src/Exception/PaymentException.php` — créé
- `src/Service/PaymentService.php` — créé
- `src/Service/OrderConfirmationMailer.php` — créé
- `src/Controller/FakePaymentController.php` — créé
- `src/EventSubscriber/OrderPaymentSubscriber.php` — créé
- `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Service/CheckoutService.php` — modifié
- `src/Controller/OrderController.php` — modifié
- `src/Controller/AccountController.php` — modifié
- `config/packages/messenger.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/services.yaml` — modifié
- `.env` — modifié
- `.env.test` — modifié
- `templates/payment/fake.html.twig` — créé
- `templates/order/confirmation.html.twig` — créé
- `templates/order/show.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — créé
- `templates/emails/order_confirmation.txt.twig` — créé
- `tests/Unit/Payment/PaymentOutcomeTest.php` — créé
- `tests/Unit/Entity/OrderPaiementTest.php` — créé
- `tests/Unit/EventSubscriber/OrderWorkflowGuardPayTest.php` — créé
- `tests/Unit/EventSubscriber/OrderWorkflowGuardCancelTest.php` — créé
- `tests/Unit/Controller/FakePaymentControllerTest.php` — créé
- `tests/Unit/Service/OrderConfirmationMailerTest.php` — créé
- `tests/Integration/Service/PaymentServiceTest.php` — créé
- `tests/Integration/Service/CheckoutServiceTest.php` — modifié
- `tests/Integration/Workflow/OrderProcessWorkflowTest.php` — modifié
- `tests/Functional/PaiementFactifTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-10_19-05_Etape-10-paiement-factice.md` — créé

## Résumé des changements

- **Passerelle**
  - `PaymentGatewayInterface` expose `initiate(Order)` (URL de la passerelle) et `capture(Order)` (référence de transaction).
  - `FakePaymentGateway` est l'alias par défaut. L'enum `PaymentOutcome` (`succes`, `echec`, `abandon`) sert de paramètre de route.
- **Contrôleur** `FakePaymentController`
  - Routes : GET `/paiement/{id}` (`app_payment`) et POST `/paiement/{id}/{outcome}` (`app_payment_process`).
  - Un jeton CSRF par action et par commande, vérifié manuellement. Accès `ORDER_VIEW` puis `ORDER_PAY` ; une commande qui n'est pas `pending_payment` redirige vers le récapitulatif.
  - Réponse 404 si la passerelle active n'est pas la factice.
- **`PaymentService`**
  - **Succès** :
    - dans une transaction, verrou `PESSIMISTIC_WRITE` sur la commande puis sur les produits triés par id ;
    - contrôle du statut (message français) et des blocages de la transition ;
    - transition `pay` ;
    - après le commit : vidage du panier, puis envoi de l'email.
  - **Échec** : flash, retour au récapitulatif.
  - **Abandon** : transition `cancel` (raison `abandoned`), retour au panier.
- **Workflow**
  - Garde `pay` : stock insuffisant ou produit supprimé.
  - Garde `cancel` : commande déjà payée (`order_already_paid`).
  - `transition.pay` : `Order::recordPayment()` (`paidAt`, `paymentReference`).
  - `completed.pay` : décrémentation du stock et mise en file de l'email.
- **Email**
  - `OrderConfirmationMailer` (`ResetInterface`) envoie l'email après le COMMIT. La file est vidée sans envoi en cas d'échec, et un échec d'envoi est journalisé sans annuler le paiement.
  - Le message `SendEmailMessage` est routé vers `sync` (choix de l'utilisateur) : les emails arrivent directement dans Mailpit.
  - L'expéditeur est fourni par `MAILER_FROM`.
- **Checkout** : relecture verrouillée de la commande en attente (`findPendingPaymentForUpdate`). Une commande payée entre-temps n'est jamais annulée (audit M1).
- **Pages**
  - Passerelle factice avec bandeau « Mode simulation », sans aucun champ de carte bancaire.
  - Page de confirmation `/commande/{id}/confirmation`.
  - Bouton « Payer » actif sur le récapitulatif.
  - Section « Mes commandes » sur `/compte`.
- **Sécurité** : `^/paiement` ajouté à `access_control` (`ROLE_USER`).
- **Écarts avec les maquettes**
  - De vrais formulaires POST remplacent le JS de la maquette.
  - Les toasts flash remplacent l'alerte de la maquette.
  - Le bouton d'échec s'appelle « Simuler échec / fonds insuffisants ».
  - Sur la confirmation, le header complet du site est conservé et un bouton « Mes commandes » remplace « Retour à l'accueil ».

## Raison

Étape 10 de `PLAN.md` (CLAUDE.md §4.3 et §4.4) : un paiement factice passant exclusivement par le workflow, avec une passerelle remplaçable par Stripe, et un paiement cohérent en cas de requêtes concurrentes. Les correctifs viennent de l'audit sécurité « après le paiement » imposé par CLAUDE.md §5.

Points reportés :
- **Avant une vraie passerelle** :
  - M3 complet : webhook signé, idempotence, contrôle du montant ;
  - M4 : capture après la vérification sous verrou, avec clé d'idempotence ;
  - B4 : `initiate()` en POST ;
  - I4 : routage mailer en préproduction.
- **Étape 12** :
  - B3 : produit désactivé au paiement ;
  - I2 : expiration ou revalidation du prix des commandes en attente ;
  - I5 : limiteur sur le POST de paiement.

## Vérification

Verdict de `verificateur` : **OK**.
- PHPUnit : 245 tests et 703 assertions, aucun échec ni dépréciation (12 min 17 s).
- `lint:container`, `lint:twig` (30 fichiers) et `lint:yaml` (34 fichiers) : OK.
- `doctrine:schema:validate` : OK.
- `workflow:dump order_process` : 6 états, 5 transitions.
- `doctrine:fixtures:load -n` : OK.
- Routes `app_payment`, `app_payment_process` et `app_order_confirmation` présentes ; `SendEmailMessage` routé vers `sync`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » (étape 10), « À faire » (reports de l'audit de l'étape 10), « Décisions » (email synchrone), « Points ouverts » (email tranché).

## Message de commit proposé

```
feat: paiement factice (passerelle, workflow pay, stock, email après commit, confirmation, mes commandes) et correctifs d'audit (étape 10)
```
