# Étape 12 — Qualité, sécurité et documentation

- **Date** : 2026-12-15 00:33
- **Branche** : security

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Orchestration, recueil de 8 décisions de l'utilisateur, mise à jour de la mémoire, de `PLAN.md` et rédaction de la fiche |
| auditeur-securite | opus | Audit complet (lecture seule) : 0 critique, 0 haute, 3 moyennes (M1 stock écrasé par l'admin, M2 en-têtes/CSP absents, M3 ports de dev exposés), 6 basses, état des restes des étapes 7 et 10 |
| redacteur-docs | haiku (claude-haiku-5-5) | `docs/devops/docker-setup.md`, `docs/architecture/overview.md`, README complété, `database-schema.md` corrigé (en parallèle de l'audit) |
| devops | sonnet | Ports sur 127.0.0.1, Mailpit épinglé `v1.34.1`, `server_tokens off`, en-têtes de sécurité nginx (snippet) ; vérifié par curl |
| dev-symfony | sonnet (Sonnet 5.5) | 14 correctifs : verrou optimiste `Product`, CSP nelmio à nonce, flash EasyAdmin échappé, Vich sans suppression, limites image/stock, journal `admin`, gardes `pay` (`product_inactive`, `price_changed`), limiteur paiement, email normalisé, timeout HTTP |
| dev-symfony | sonnet | PHPStan niveau 6 (47 erreurs corrigées, 0 baseline) et PHP-CS-Fixer (~30 fichiers reformatés) |
| testeur | sonnet (Sonnet 5.5) | ~93 nouveaux tests, tous verts, aucun bug bloquant |
| verificateur | haiku (claude-haiku-5-5) | SUCCÈS |

**Échecs et reprises** : `devops` : premier `docker compose up -d` en échec transitoire (port 8080 encore réservé par Docker Desktop), second essai réussi sans changement.

## Décisions de l'utilisateur

- Paiement refusé si un produit de la commande a été désactivé ; prix revalidé au paiement (refus + retour au panier).
- Remboursement sans remise en stock.
- PHPStan + PHP-CS-Fixer ajoutés.
- Verrou optimiste sur `Product` (M1) ; CSP via `nelmio/security-bundle` (M2) ; ports de dev sur 127.0.0.1 (M3).
- Message « email déjà utilisé » conservé à l'inscription (M2 de l'étape 7 abandonné).

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.gitignore` — modifié
- `.php-cs-fixer.dist.php` — créé
- `README.md` — modifié
- `assets/admin.js` — créé
- `compose.yaml` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/bundles.php` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/nelmio_security.yaml` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `config/preload.php` — modifié
- `config/reference.php` — modifié
- `docker/nginx/default.conf` — modifié
- `docker/nginx/security-headers.conf` — créé
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/overview.md` — créé
- `docs/devops/docker-setup.md` — créé
- `documentation-dev/2026-12-15_00-33_Etape-12-qualite-securite-documentation.md` — créé
- `importmap.php` — modifié
- `migrations/Version20261214213325.php` — créé
- `phpstan.dist.neon` — créé
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Controller/SecurityController.php` — modifié
- `src/Dto/RegistrationData.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/EventSubscriber/Admin/AdminOptimisticLockSubscriber.php` — créé
- `src/EventSubscriber/Admin/CategoryDeletionGuardSubscriber.php` — modifié
- `src/EventSubscriber/OrderPaymentSubscriber.php` — modifié
- `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` — modifié
- `src/Exception/PaymentException.php` — modifié
- `src/Factory/CategoryFactory.php` — modifié
- `src/Factory/ProductFactory.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Security/CspRequestMatcher.php` — créé
- `src/Service/Admin/OrderAdminTransitioner.php` — modifié
- `src/Service/OrderConfirmationMailer.php` — modifié
- `src/Service/PaymentService.php` — modifié
- `src/Story/AppStory.php` — modifié
- `symfony.lock` — modifié
- `templates/admin/order/items_field.html.twig` — modifié
- `templates/admin/order/transition_action.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — créé
- `tests/Functional/Admin/BackOfficeTest.php` — modifié
- `tests/Functional/Admin/SecuriteBackOfficeTest.php` — créé
- `tests/Functional/CatalogueTest.php` — modifié
- `tests/Functional/CommandeTest.php` — modifié
- `tests/Functional/Component/ComposantsPanierTest.php` — modifié
- `tests/Functional/PaiementCommandeObsoleteTest.php` — créé
- `tests/Functional/PaiementFactifTest.php` — modifié
- `tests/Functional/PolitiqueSecuriteContenuTest.php` — créé
- `tests/Integration/Admin/JournalTransitionAdminTest.php` — créé
- `tests/Integration/Admin/OrderAdminTransitionerTest.php` — modifié
- `tests/Integration/Dto/RegistrationDataUniqueTest.php` — créé
- `tests/Integration/Entity/ProductVersionTest.php` — créé
- `tests/Integration/Upload/RemplacementImageProduitTest.php` — créé
- `tests/Integration/Workflow/OrderProcessWorkflowTest.php` — modifié
- `tests/Unit/Controller/FakePaymentControllerTest.php` — modifié
- `tests/Unit/Dto/CatalogFilterTest.php` — modifié
- `tests/Unit/Dto/RegistrationDataTest.php` — créé
- `tests/Unit/Entity/OrderReferenceTest.php` — modifié
- `tests/Unit/Entity/ProductContraintesTest.php` — créé
- `tests/Unit/EventSubscriber/Admin/AdminOptimisticLockSubscriberTest.php` — créé
- `tests/Unit/EventSubscriber/OrderWorkflowGuardCancelTest.php` — modifié
- `tests/Unit/EventSubscriber/OrderWorkflowGuardPayTest.php` — modifié
- `tests/Unit/EventSubscriber/OrderWorkflowGuardSubscriberTest.php` — modifié
- `tests/Unit/Live/ProtectionRequeteLiveTest.php` — modifié
- `tests/Unit/Security/CspRequestMatcherTest.php` — créé
- `tests/Unit/Service/OrderReferenceGeneratorTest.php` — modifié
- `tests/Unit/Service/PriceFormatterTest.php` — modifié
- `tests/Unit/Service/UserRegistrationTest.php` — modifié
- `tests/bootstrap.php` — modifié
- `tests/object-manager.php` — créé
- `PLAN.md` — modifié
- `documentation-dev/2026-12-15_00-33_Etape-12-qualite-securite-documentation.md` — créé

## Résumé des changements

- **Infrastructure** : ports publiés sur 127.0.0.1 ; Mailpit épinglé ; nginx sans version, en-têtes X-Frame-Options DENY, nosniff, Referrer-Policy, Permissions-Policy (`docker/nginx/security-headers.conf`, répété dans `location /uploads/products/`).
- **CSP** : `nelmio/security-bundle`, CSP seule (les autres en-têtes restent à nginx), nonce sur l'importmap et via `<meta name="csp-nonce">` pour Turbo, `level1_fallback: false` (le `'unsafe-inline'` vu en dev vient de la barre de debug), `/_wdt` et `/_profiler` exclus (`CspRequestMatcher`). Plus de handler inline : confirmation admin via `data-confirm` (`assets/admin.js`).
- **Back-office** : verrou optimiste (`Product::$version`, champ caché `versionSoumise`, `AdminOptimisticLockSubscriber` → flash + 303) ; flash EasyAdmin sans `|raw` (surcharge) ; prix des lignes via `|price` ; `MoneyField` en `input: integer` ; journal Monolog `admin` (transitions, promotions/rétrogradations) dans `var/log/admin_<env>.log`.
- **Produit** : stock ≤ 1 000 000 ; image ≤ 4000 × 4000 px ; Vich `delete_on_update/remove: false` (images de démo partagées et images des commandes passées préservées).
- **Paiement** : gardes `pay` `product_inactive` et `price_changed` avec retour au panier (`PaymentException::isBackToCart()`) ; limiteur `payment` 10/min par utilisateur (flash + 303).
- **Inscription** : email normalisé (trim + minuscules) dans `RegistrationData` ; timeout 3 s / 5 s sur le client HTTP par défaut (`NotCompromisedPassword`).
- **Qualité** : PHPStan 2.4 niveau 6 sur `src/` et `tests/` (0 erreur) ; PHP-CS-Fixer (`@Symfony`, `@Symfony:risky`, `@PHP84Migration`) ; scripts `composer phpstan`, `composer cs`, `composer cs:fix`.
- **Documentation** : `docs/devops/docker-setup.md`, `docs/architecture/overview.md`, README et `database-schema.md` à jour.

## Raison

Étape 12 de `PLAN.md` : couverture des parties critiques, audit de sécurité complet et correctifs, documentation, outillage qualité optionnel.

## Vérification

`verificateur` : **SUCCÈS**. lint:container, lint:twig (35), lint:yaml (35), `doctrine:schema:validate`, migrations à jour (3), `composer phpstan` 0 erreur (119 fichiers), `composer cs` 0 fichier, `composer audit` aucun avis. PHPUnit complet : **379 tests, 1166 assertions**, 0 échec (29 min 49 s). En-têtes HTTP présents une seule fois, ports liés à 127.0.0.1.

Non vérifié : rendu réel sous CSP dans un navigateur (aucun navigateur headless disponible) — recette manuelle à faire.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise (étape 12), À faire (points traités cochés, restes), Décisions (choix de l'utilisateur de l'étape 12).

## Message de commit proposé

```
feat: qualité et sécurité (étape 12)

Correctifs d'audit : verrou optimiste produit, CSP à nonce (nelmio),
en-têtes nginx, ports de dev sur 127.0.0.1, flash EasyAdmin échappé,
limites image/stock, journal admin, gardes de paiement (produit
désactivé, prix modifié), limiteur de paiement, email normalisé.
PHPStan niveau 6 et PHP-CS-Fixer ; documentation Docker et architecture ;
tests (379 verts).
```
