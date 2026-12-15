# Étape 13 — CI GitHub Actions et préparation de la préproduction

- **Date** : 2026-12-15 05:01
- **Branche** : preproduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Orchestration, recueil des décisions (VPS, TLS, emails, données, secrets), mémoire, plan, fiche |
| auditeur-securite | opus (Claude Opus 5.5) | Audit avant préproduction (lecture seule) : aucune faille critique dans le code ; 7 points bloquants préprod (H1 `app:create-admin`, secrets, chaîne prod absente, `trusted_*` vides, `DEFAULT_URI`, `APP_ENV`, mailer), points importants et exigences CI |
| dev-symfony | sonnet | `app:create-admin`, `app:load-demo-catalog` + `DemoCatalogLoader` (`config/demo-catalog.json`, réutilisé par `AppStory`), `when@prod` (cookies, trusted proxies/hosts), Liip `data_root` limité aux uploads, exclusion Factory/Story/DataFixtures en prod, logs admin sur stderr, strict_types `public/index.php`, bandeau démo sur le paiement (en parallèle de devops) |
| devops | sonnet (Sonnet 5.5) | CI `.github/workflows/ci.yml`, Dockerfile multi-stage, `compose.prod.yaml` (Caddy, nginx interne, MariaDB et Mailpit non exposés), `prod.ini`, `prod.conf`, `Caddyfile`, `.env.prod.local.dist`, docs ; test de fumée d'une pile prod locale (`rhythmika-prodtest`) puis suppression |
| verificateur | haiku (claude-haiku-5-5) | SUCCÈS |

**Échecs et reprises** : aucun échec d'agent. Côté devops, corrections en cours de route : `importmap:install` ajouté au build (sinon `asset-map:compile` échouait), Caddyfile monté en dossier (un montage de fichier casse au changement d'inode), `X-Forwarded-Port` retiré (URL en `:0`). Fausse alerte de l'audit (B3/I2 de l'étape 10 « restants ») : déjà faits et testés à l'étape 12, non relancés.

## Décisions de l'utilisateur

- Pas encore de VPS : CI + préparation prod, sans déploiement réel.
- TLS par Caddy (Let's Encrypt) devant nginx ; Mailpit interne non exposé (tunnel SSH), envoi sync ; catalogue de démo sans comptes ; secrets dans `.env.prod.local` non versionné (droits 600).
- Par défaut (session) : actions GitHub épinglées par SHA ; paiement factice visible avec mention « boutique de démonstration ».

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.dockerignore` — modifié
- `.env.prod.local.dist` — créé
- `.github/workflows/ci.yml` — créé
- `.gitignore` — modifié
- `compose.prod.yaml` — créé
- `compose.yaml` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/demo-catalog.json` — créé
- `config/packages/framework.yaml` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/notifier.yaml` — modifié
- `config/services.yaml` — modifié
- `docker/caddy/Caddyfile` — créé
- `docker/nginx/prod.conf` — créé
- `docker/php/Dockerfile` — modifié
- `docker/php/conf.d/prod.ini` — créé
- `docs/devops/docker-setup.md` — modifié
- `docs/devops/github-actions.md` — créé
- `docs/devops/vps-preprod.md` — créé
- `documentation-dev/2026-12-15_05-01_Etape-13-CI-et-preparation-preproduction.md` — créé
- `public/index.php` — modifié
- `src/Command/CreateAdminCommand.php` — créé
- `src/Command/LoadDemoCatalogCommand.php` — créé
- `src/Service/DemoCatalogLoader.php` — créé
- `src/Story/AppStory.php` — modifié
- `templates/_partials/product_image.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `tests/Functional/PaiementFactifTest.php` — modifié
- `tests/Integration/Command/CreateAdminCommandTest.php` — créé
- `tests/Integration/Command/LoadDemoCatalogCommandTest.php` — créé
- `PLAN.md` — modifié
- `documentation-dev/2026-12-15_05-01_Etape-13-CI-et-preparation-preproduction.md` — créé

(`documentation-dev/2026-12-15_03-44_Lien-Administration-en-tete.md`, également non suivi, relève de la fiche précédente.)

## Résumé des changements

- **CI** (`ci.yml`) : `push` / `pull_request` uniquement, `permissions: contents: read`, `concurrency`, `timeout-minutes: 30`, `persist-credentials: false`, actions épinglées par SHA (checkout v7.0.1, setup-php 2.40.0, cache v6.1.0, via `git ls-remote`), aucun secret. Job `qualite-tests` : MariaDB 11.4.14 de service, composer validate/install/audit, lints, `composer cs`, PHPStan, migrations + `schema:validate` sur `app_test`, Tailwind, PHPUnit. Job `build-prod` : install `--no-dev`, warmup + `lint:container --env=prod`, assets, `docker build` des cibles `prod` et `nginx-prod` (sans push), `compose config` et `caddy validate`.
- **Images** épinglées au patch (php 8.5.13-fpm-bookworm, composer 2.11.3, nginx 1.27.5-alpine, caddy 2.11.9-alpine, mariadb 11.4.14, mailpit v1.34.1) ; `composer.json` : `php >=8.5`, plateforme 8.5.13.
- **Dockerfile multi-stage** (base / dev / build-prod / prod / nginx-prod), contexte racine ; image prod : `www-data`, code en lecture seule, écriture limitée à `var/`, uploads, `public/media/`, sessions ; OPcache sans revalidation.
- **`compose.prod.yaml`** : Caddy seul exposé (80/443, HSTS), nginx interne, php `APP_ENV=prod`/`APP_DEBUG=0`, MariaDB sans port et mots de passe `${...:?}`, Mailpit sans port (IP fixe, tunnel SSH), volumes nommés (base, uploads, media, sessions, caddy), healthchecks, `SYMFONY_TRUSTED_PROXIES` = sous-réseau interne, `SYMFONY_TRUSTED_HOSTS` et `DEFAULT_URI` dérivés de `SERVER_NAME`.
- **Application** :
  - `app:create-admin [email] [--promote]` : saisie masquée, mêmes règles que l'inscription, refus en non-interactif, aucune option mot de passe ;
  - `app:load-demo-catalog` : 7 catégories, 36 produits, refus si le catalogue n'est pas vide ;
  - prod : cookies `Secure`/`HttpOnly`/`SameSite=Lax`, logs JSON sur stderr, Liip limité à `public/uploads/products`, Factory/Story/DataFixtures exclus du conteneur prod.
- **Documentation** : `docs/devops/github-actions.md`, `docs/devops/vps-preprod.md` (premier déploiement, tunnel Mailpit, sauvegardes, rotation des secrets, une seule réplique php), `docker-setup.md` mis à jour.

## Raison

Étape 13 de `PLAN.md` : CI à chaque push / pull request et préproduction sûre, prête à déployer dès qu'un VPS sera disponible.

## Vérification

`verificateur` : **SUCCÈS**. lint:container, lint:twig (35), lint:yaml (35), `doctrine:schema:validate`, `composer validate --strict`, `composer audit` (aucun avis), `composer phpstan` 0 erreur (125 fichiers), `composer cs` 0 fichier. PHPUnit complet : **398 tests, 1310 assertions**, 0 échec (21 min 56 s). Builds `prod` et `nginx-prod` OK ; `compose.prod.yaml config` OK avec variables factices, échec attendu sans `DB_PASSWORD` ; workflow conforme (déclencheurs, permissions, SHA, aucun secret). Fixtures dev rechargées, catalogue et miniatures Liip OK. Test de fumée prod (devops) : `/` 200, `/_profiler` 404, `/.env` 403, HSTS + en-têtes + CSP, cookie Secure, hôte inconnu 400.

Non vérifié : exécution réelle du workflow sur GitHub, Let's Encrypt réel, `app:create-admin` en interactif dans la pile prod, procédures de sauvegarde/restauration.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise (étape 13), À faire (préprod), Décisions (étape 13).

## Message de commit proposé

```
feat: CI GitHub Actions et préparation de la préproduction (étape 13)

CI (qualité, tests sur MariaDB, build de l'image prod), Dockerfile
multi-stage, compose.prod (Caddy TLS, nginx interne, base et Mailpit non
exposés), app:create-admin, app:load-demo-catalog, durcissement prod
(cookies, proxys de confiance, Liip, logs), documentation de déploiement.
```
