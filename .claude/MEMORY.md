# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-10** — Branche `commande`. Étapes 0 à 9 de `PLAN.md` terminées (0 à 8 fusionnées dans `main`, PR #4 à #9).
  - Modèle (étape 4) : `User`, `Category`, `Product` (`level`, `slug`), `Order` (table `orders`), `OrderItem` ; schéma dans `docs/architecture/database-schema.md`, ADR 0001.
  - Démo (étape 5) : 7 catégories, 36 produits (32 actifs), comptes `admin@rhythmika.test` / `client@rhythmika.test` (mot de passe `password`). `AppFixtures` refuse tout environnement autre que `dev` / `test`.
  - Catalogue (étape 6) : `app_home` `/`, `app_catalog` `/produits` (filtres `categorie`, `niveau`, `prixMax`), `app_category_show`, `app_product_show` `/produit/{uuid}`.
  - Design : maquettes Stitch dans `design/` (ignoré par git) ; Tailwind v4.3.5 via `symfonycasts/tailwind-bundle`, tokens en `@theme` dans `assets/styles/app.css` ; composants `Button`, `Badge`, `HeaderLink`, partials `section_header`, `form_field`. Build : `tailwind:build --watch` en dev ; `--minify` puis `asset-map:compile` en prod.
  - Authentification (étape 7) : `app_login` `/connexion` (form_login, CSRF), `app_logout` `/deconnexion` (POST + CSRF), `app_register` `/inscription` (DTO `RegistrationData`, `UserRegistration`, ROLE_USER imposé, connexion automatique), `app_account` `/compte`. `login_throttling` 5/min, limiteur `registration` 5/h par IP, `symfony/lock` (`LOCK_DSN=flock`). Locale par défaut `fr`. `^/admin` réservé à ROLE_ADMIN (pas encore de route).
  - Audit `auditeur-securite` fait (aucune faille critique) ; correctifs bloquants appliqués. Restes reportés : voir « À faire ».
  - Panier (étape 8) : `CartService` (session `cart` = `[uuid => int]`, aucun prix ; plafond min(stock, 99) ; purge des produits inactifs, inconnus ou en rupture ; `getLines()` en une requête `findActiveByUuids`). Live Components `AddToCartButtonComponent`, `CartLiveComponent`, `CartCounter` (header desktop et mobile) ; événement Live `cart:updated`, événement navigateur `cart:notify` (toast via le contrôleur Stimulus `cart-toast`). Page `app_cart` `/panier`.
  - Commande (étape 9, ADR 0002) : workflow `order_process` (`state_machine`, marking store `method`, transitions `checkout`, `pay`, `ship`, `cancel`, `refund`) ; `CheckoutService::placeOrder()` (transaction, refus si le panier a été ajusté, réutilisation d'une commande `pending_payment` identique, sinon annulation `superseded` et nouvelle commande) ; référence `RHY-AAAA-NNNNNN` via `OrderReferenceGenerator` (table `order_reference_counter`, dans une transaction) ; garde `checkout` dans `OrderWorkflowGuardSubscriber` ; `OrderVoter` (`ORDER_VIEW`, `ORDER_PAY`) ; routes `app_checkout` POST `/commande` (CSRF manuel : jeton invalide → flash et retour au panier) et `app_order_show` `/commande/{uuid}`. Le panier n'est PAS vidé au checkout.
  - Étape 10 (points d'accroche) : routes `/paiement/{id}` (`ORDER_PAY`) et `/commande/{id}/confirmation` ; succès = verrou `PESSIMISTIC_WRITE` sur les produits triés par id, garde `pay` sur le stock, `Order::recordPayment()` dans un listener `transition.pay`, subscriber `completed.pay` (stock + email), puis vidage complet du panier ; échec = flash et retour au récapitulatif ; abandon = `cancel` et retour au panier ; activer le bouton « Payer » de `templates/order/show.html.twig` ; trancher l'email (`sync` ou `messenger:consume`).
  - Tests : 189 verts dans `tests/Unit`, `tests/Integration` (base `IntegrationTestCase`) et `tests/Functional` (suite complète d'environ 9 min sous `/mnt/c` ; un seul PHPUnit à la fois, sinon le reset de la base casse). En test, Live active son `testMode` (en-têtes `X-Requested-With` / `Accept` non exigés) : la protection des requêtes Live est testée unitairement sur `LiveComponentSubscriber`. Dans un WebTestCase, appeler `static::createClient()` avant toute factory ; réinitialiser les limiteurs entre tests (helper `creerClient()`).
  - Base de test : droits `GRANT ALL` sur `app_test` et `app_test%` donnés à `app` via root (dev local), à refaire si le volume `database_data` est recréé.
  - Docker Desktop doit être lancé sous Windows, sinon `docker` est introuvable dans WSL.
  - Démo : 1 commande `cart`, 3 `pending_payment` (RHY-2026-000001 à 000003), 1 `cancelled` (000004), toutes via le workflow.
  - Prochaine étape : **étape 10** (paiement factice, `dev-symfony` puis `testeur` et `auditeur-securite`), avec les maquettes `rhythmika_paiement_paiement` et `rhythmika_confirmation_confirmation`.

## À faire

- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)
- [ ] Étape 11 (audit étape 7, I3) : `#[IsGranted('ROLE_ADMIN')]` sur `DashboardController` en plus de l'`access_control`, et test 403 / redirection de `/admin`
- [ ] Étape 12 (audit étape 7) : en-têtes de sécurité HTTP et CSP (B4) ; délai maximal et journalisation pour `NotCompromisedPassword` (B2) ; normalisation de l'email dans le DTO et collation `utf8mb4_bin` (B3) ; éventuellement message neutre + vérification d'email (M2 complet)
- [ ] Étape 13 (audit étape 7, **bloquant**) : aucune fixture ni compte `password` en préproduction, commande `app:create-admin` (H1) ; `trusted_proxies` / `trusted_headers` / `trusted_hosts` et `cookie_secure: true` (M3) ; secrets prod par variables d'environnement ou `secrets:set` (B5) ; `data_root` Liip limité aux uploads (I4) ; `APP_ENV=prod`, `APP_DEBUG=0` (I5) ; remesurer l'énumération par temps de réponse à la connexion (I2)
- [ ] Script d'initialisation MariaDB (droits de `app` sur `app_test`) pour que la base de test survive à la recréation du volume — agent `devops`

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).

- Famille d'instruments : **percussions** (2026-12-01).
- Public cible : **passionnés de musique et débutants** (2026-12-01).
- Langues de la future traduction : **anglais, néerlandais** ; arabe à confirmer (2026-12-01).
- Design : reproduire fidèlement les maquettes Stitch de `design/` ; intégration Tailwind v4 via `symfonycasts/tailwind-bundle` (sans Node), vraies données à la place des textes de démo (2026-12-10).
- Commande et workflow (ADR 0002, 2026-12-10) :
  - `state_machine` `order_process` avec les transitions `checkout`, `pay`, `ship`, `cancel` (depuis `cart` ou `pending_payment`) et `refund` (depuis `paid` ou `shipped`), et des gardes PHP ;
  - commande créée au clic sur « Commander » par `CheckoutService`, dans une transaction. Une commande `pending_payment` identique est réutilisée ; sinon l'ancienne est annulée ;
  - le panier est vidé après le paiement réussi, pas au checkout ;
  - aucun verrou au checkout, verrou pessimiste sur les produits au paiement ;
  - référence `RHY-AAAA-NNNNNN` tirée d'une table compteur annuelle (dérogation UUID assumée) ;
  - adresse de livraison reportée.
- Emplacement du projet : il **reste sous `/mnt/c/Users/mohan/Desktop/tp-Rhythmika`** (choix de l'utilisateur, 2026-12-04) malgré la recommandation `/home/...` de `CLAUDE.md` — ne plus proposer de le déplacer.
- Modèle de données (ADR 0001, 2026-12-10) : entités `User`, `Category` (type d'instrument, un niveau), `Product`, `Order` (table `orders`), `OrderItem` ; UUIDv7 pour toutes (BINARY(16)) ; montants `INT UNSIGNED` en centimes ; `OrderItem` immuable (`readOnly`, `ON DELETE SET NULL` sur le produit) ; statut via `enumType: OrderStatus` et marking store sur `getMarking()`/`setMarking()`, jamais de `setStatus()` ; dates `datetime_immutable` via `TimestampableTrait`. Ajout validé le 2026-12-10 : `Product::level` (enum `ProductLevel`) et `Product::slug` unique. Détail : `docs/architecture/database-schema.md`.
- Étape 9, choix de l'utilisateur (2026-12-10) : pas d'adresse de livraison pour l'instant ; référence `RHY-AAAA-NNNNNN` (6 chiffres, remise à zéro annuelle) ; panier vidé entièrement après paiement réussi ; page « Mes commandes » souhaitée plus tard (étape 10 ou 12) ; pas d'annulation automatique des commandes `pending_payment` abandonnées.

## Points ouverts

- Langue arabe de la future traduction : à confirmer.
- Modèle de données (ADR 0001) : adresse de livraison (reportée, choix du 2026-12-10), traduction du contenu. Référence lisible et verrouillage du stock tranchés par l'ADR 0002.
- Étape 10 : email de confirmation — Messenger envoie les emails sur le transport `async` Doctrine sans worker ; choisir un routage `sync` ou un `messenger:consume` pour qu'ils arrivent dans Mailpit.
