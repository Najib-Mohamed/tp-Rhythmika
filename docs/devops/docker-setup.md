# Stack Docker de développement

Référence : `compose.yaml`, `docker/nginx/default.conf`, `docker/nginx/security-headers.conf`, `docker/php/Dockerfile`, `docker/php/conf.d/dev.ini`.
Préproduction : [vps-preprod.md](vps-preprod.md) (`compose.prod.yaml`) · CI : [github-actions.md](github-actions.md).
Retour : [README](../../README.md) · [Architecture](../architecture/overview.md)

En développement, toutes les briques tournent dans des conteneurs. Toute commande Symfony, Composer ou PHPUnit s'exécute dans le conteneur `php` :

```bash
docker compose exec php <commande>
```

Le projet est prévu pour WSL2 (Windows 11) ; voir la section [WSL2](#wsl2-et-performances).

---

## 1. Services

| Service | Image | Port hôte | Rôle |
|---|---|---|---|
| `nginx` | `nginx:1.27-alpine` | `127.0.0.1:8000` → 80 | Serveur HTTP, front controller `public/index.php`, sert `public/uploads/products/` |
| `php` | build `docker/php/Dockerfile`, cible `dev` (`php:8.5.13-fpm-bookworm`) | aucun (`9000` interne) | PHP-FPM, Composer, console Symfony |
| `database` | `mariadb:11.4` | aucun (`3306` interne) | Base `app` (et `app_test*` pour les tests) |
| `phpmyadmin` | `phpmyadmin:5` | `127.0.0.1:8080` → 80 | Interface d'administration de la base |
| `mailer` | `axllent/mailpit:v1.34.1` | `127.0.0.1:1025` (SMTP), `127.0.0.1:8025` (interface web) | Capture des emails |

Le projet s'exécute dans un seul conteneur `php` (volume `.:/var/www/html`). `nginx` monte le même dossier en lecture seule.

Adresses de dev :

- site : `http://localhost:8000`
- phpMyAdmin : `http://localhost:8080` (serveur `database`)
- Mailpit : `http://localhost:8025`

**Tous les ports publiés sont liés à `127.0.0.1`** : les services de dev ne sont pas joignables depuis le réseau local (phpMyAdmin et Mailpit n'ont pas d'authentification). Mailpit est épinglé sur `v1.34.1` (plus de `latest`) ; `mariadb:11.4`, `nginx:1.27-alpine` et `phpmyadmin:5` suivent un tag majeur/mineur en dev ; la préproduction utilise des tags au patch (`mariadb:11.4.14`, `nginx:1.27.5-alpine`, `caddy:2.11.9-alpine`).

La base n'est pas publiée sur l'hôte : on passe par phpMyAdmin ou par un client exécuté dans le conteneur.

### Image PHP (`docker/php/Dockerfile`, multi-stage)

Le contexte de build est la **racine du projet** (`context: .`, `dockerfile: docker/php/Dockerfile`) ; `.dockerignore` (racine) exclut `vendor`, `var`, `.git`, `.env*.local`, `tests`, `docs`, `design`, `documentation-dev`, etc. Versions épinglées au patch : `php:8.5.13-fpm-bookworm`, `composer:2.11.3`.

| Stade | Usage | Contenu |
|---|---|---|
| `base` | commun | PHP-FPM, extensions `intl`, `pdo_mysql`, `gd`, `zip`, paquets `git`/`unzip`/libs, Composer |
| `dev` | **cible de `compose.yaml`** | `conf.d/dev.ini` (`memory_limit` 512M, uploads 10M / `post_max_size` 12M, fuseau `Europe/Brussels`, OPcache revalidé à chaque requête), utilisateur `app` aligné sur `HOST_UID` / `HOST_GID` ; le code est monté en volume |
| `build-prod` | jetable | `composer install --no-dev --classmap-authoritative`, `importmap:install`, `tailwind:build --minify`, `asset-map:compile`, `cache:warmup` (`APP_ENV=prod`, `APP_SECRET` factice de build) |
| `prod` | image de préproduction | résultat de `build-prod`, `conf.d/prod.ini` (`opcache.validate_timestamps=0`, préchargement, `display_errors=Off`, `expose_php=Off`, cookie de session `secure`), utilisateur `www-data`, code en lecture seule ; seuls `var/`, `public/uploads/products/`, `public/media/` et `/var/lib/php/sessions` sont inscriptibles |
| `nginx-prod` | Nginx de préproduction | `nginx:1.27.5-alpine` + `docker/nginx/prod.conf` + `public/` de l'image (sans uploads ni media, montés en volumes) |

Le comportement de dev est inchangé : `docker compose up -d --build` construit la cible `dev`. Construire la production à la main : `docker build -f docker/php/Dockerfile --target prod -t rhythmika-php:prod .`. Aucun secret n'est copié dans l'image (`.env.*.local` exclus, `APP_SECRET` factice au build).

### Nginx (`docker/nginx/default.conf`)

- `client_max_body_size 12M`, cohérent avec `post_max_size` ;
- `/uploads/products/` servi directement (`expires 7d`) ;
- `server_tokens off` (pas de version dans `Server`) ;
- en-têtes de sécurité, tous avec `always`, définis dans `docker/nginx/security-headers.conf` (monté dans `/etc/nginx/snippets/`) : `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`. Le snippet est inclus dans le `server` et répété dans chaque `location` qui a ses propres `add_header` (un `add_header` local annule les en-têtes hérités) : toute nouvelle `location` avec `add_header` doit refaire l'`include` ;
- pas de `Content-Security-Policy` dans Nginx (gérée côté Symfony) ; pas de HSTS en dev (HTTP), à ajouter en préproduction/production en HTTPS ;
- seul `/index.php` est transmis à `php:9000` (FastCGI) ; tout autre `*.php` renvoie 404.

---

## 2. Variables d'environnement

Les valeurs par défaut de dev sont dans `compose.yaml` (identifiants de développement, non secrets). Les surcharger par l'environnement de l'hôte ou par un fichier `.env.local` / `.env.docker` non commité (ignorés par `.gitignore`).

| Variable | Service | Rôle |
|---|---|---|
| `DB_USER`, `DB_PASSWORD`, `DB_NAME` | `database`, `php` | Utilisateur applicatif, mot de passe, base (défauts : `app`) |
| `DB_ROOT_PASSWORD` | `database` | Mot de passe root MariaDB (utilisé pour les opérations d'administration) |
| `HOST_UID`, `HOST_GID` | build `php` | Droits des fichiers créés dans le conteneur (défaut 1000) |
| `DATABASE_URL` | `php` | Connexion Doctrine, `serverVersion=11.4.0-MariaDB`, `charset=utf8mb4` |
| `MAILER_DSN` | `php` | `smtp://mailer:1025` (Mailpit) |
| `APP_ENV`, `APP_SECRET` | `.env` | Environnement Symfony ; `APP_SECRET` ne doit pas être commité en production |
| `MAILER_FROM` | `.env` | Expéditeur des emails transactionnels |
| `LOCK_DSN` | `.env` | Store de `symfony/lock` (`flock`) |
| `MESSENGER_TRANSPORT_DSN` | `.env` | Transport `async` de Messenger (`doctrine://`) ; les emails actuels partent en `sync` |
| `DEFAULT_URI` | `.env` | URL de base pour les commandes console (`http://localhost`) |

`compose.yaml` injecte `DATABASE_URL` et `MAILER_DSN` dans le conteneur `php` : les variables réelles l'emportent sur `.env`.

Pour la préproduction, les secrets vont dans `.env.prod.local` (non versionné, modèle `.env.prod.local.dist`) et `compose.prod.yaml` ne définit aucune valeur par défaut : voir [vps-preprod.md](vps-preprod.md).

---

## 3. Démarrage

```bash
# Depuis la racine du projet (hôte)
docker compose up -d --build
docker compose ps          # tous les services doivent être "running" ou "healthy"

# Dans le conteneur php
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose exec php php bin/console tailwind:build --minify
```

Le service `php` attend que `database` soit `healthy` (healthcheck `healthcheck.sh --connect --innodb_initialized`).

Vérification rapide :

```bash
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
```

---

## 4. Commandes courantes

| Besoin | Commande |
|---|---|
| Console Symfony | `docker compose exec php php bin/console <commande>` |
| Lister les routes | `docker compose exec php php bin/console debug:router` |
| Créer une migration | `docker compose exec php php bin/console make:migration` |
| Appliquer les migrations | `docker compose exec php php bin/console doctrine:migrations:migrate -n` |
| Statut des migrations | `docker compose exec php php bin/console doctrine:migrations:status` |
| Vérifier mapping / base | `docker compose exec php php bin/console doctrine:schema:update --dump-sql` (affiche « Nothing to update » si synchro ; ne modifie rien) |
| Recharger la démo | `docker compose exec php php bin/console doctrine:fixtures:load -n` |
| Graphe du workflow | `docker compose exec php php bin/console workflow:dump order_process` |
| Tests complets | `docker compose exec php php bin/phpunit` |
| Un fichier de test | `docker compose exec php php bin/phpunit tests/Unit/Service/CartServiceTest.php` |
| Un test par nom | `docker compose exec php php bin/phpunit --filter nomDuTest` |
| Composer | `docker compose exec php composer require <paquet>` |
| Analyse statique (PHPStan, niveau 6) | `docker compose exec php composer phpstan` (lit `phpstan.dist.neon` ; nécessite le cache `dev` : `var/cache/dev/App_KernelDevDebugContainer.xml`) |
| Style de code, contrôle (PHP-CS-Fixer) | `docker compose exec php composer cs` (aucune modification, affiche le diff) |
| Style de code, correction | `docker compose exec php composer cs:fix` |
| Shell dans `php` | `docker compose exec php bash` |
| Logs | `docker compose logs -f nginx` (ou `php`, `database`) |

Ne jamais utiliser `doctrine:schema:update --force` : les modifications passent par des migrations.

Comptes de démo (fixtures, environnements `dev` et `test` uniquement) : `admin@rhythmika.test` (ROLE_ADMIN) et `client@rhythmika.test`, mot de passe `password`. Ces comptes sont **réservés au développement** : ils ne doivent pas exister en préproduction (`AppFixtures` refuse tout autre environnement).

---

## 5. Base de test

Le test utilise la base `app_test` : Doctrine ajoute le suffixe `_test` (`dbname_suffix` dans `config/packages/doctrine.yaml`, avec `TEST_TOKEN` si ParaTest est utilisé).

L'utilisateur `app` doit avoir les droits sur `app_test` et `app_test*`. Ces droits sont accordés par `root` ; ils se perdent si le volume `database_data` est recréé. Commande de (ré)attribution, sans mot de passe en clair dans la doc :

```bash
docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "GRANT ALL PRIVILEGES ON \`app_test%\`.* TO \`app\`@\`%\`; FLUSH PRIVILEGES;"'
```

Vérification :

```bash
docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "SHOW GRANTS FOR \`app\`@\`%\`;"'
```

Lancer un seul PHPUnit à la fois : les tests fonctionnels réinitialisent la base, deux exécutions en parallèle se gênent.

Un script d'initialisation MariaDB (`docker-entrypoint-initdb.d`) rendrait ces droits permanents : il reste à écrire (point ouvert de `.claude/MEMORY.md`).

---

## 6. Build Tailwind (sans Node.js)

Tailwind v4 est piloté par `symfonycasts/tailwind-bundle` (binaire `v4.3.5`, pas de Node.js). La source est `assets/styles/app.css` ; la sortie est `var/tailwind/app.built.css` (dossier `var/`, ignoré par git).

```bash
# Développement : reconstruction à chaque modification (terminal dédié)
docker compose exec php php bin/console tailwind:build --watch

# Build ponctuel
docker compose exec php php bin/console tailwind:build

# Production : minification, puis compilation AssetMapper
docker compose exec php php bin/console tailwind:build --minify
docker compose exec php php bin/console asset-map:compile
```

Le lien entre `var/tailwind/app.built.css` et les pages servies n'a pas été vérifié dans ce dépôt : si une page apparaît sans style, relancer `tailwind:build` puis vérifier la sortie de `debug:asset-map`.

---

## 7. Emails

Les emails partent en SMTP vers Mailpit (`smtp://mailer:1025`). Ils sont consultables sur `http://localhost:8025`.

Le routage est défini dans `config/packages/messenger.yaml` : `SendEmailMessage` est routé en `sync` (envoi immédiat, après le COMMIT du paiement). Le passage en `async` avec un worker (`docker compose exec php php bin/console messenger:consume async`) est prévu pour la préproduction.

Test d'envoi : `docker compose exec php php bin/console mailer:test`.

---

## 8. WSL2 et performances

- Docker Desktop doit être **lancé sous Windows** avant toute commande ; sinon `docker` est introuvable dans WSL.
- `CLAUDE.md` recommande de garder le projet dans le système de fichiers Linux (`/home/...`). Le projet est actuellement sous `/mnt/c/...`, choix de l'utilisateur (2026-12-04). Conséquences : I/O plus lentes (la suite de tests complète dure plusieurs dizaines de minutes) et droits de fichiers à surveiller.
- Les UID/GID du conteneur `php` suivent `HOST_UID` / `HOST_GID` : si les fichiers créés dans `var/` ou `public/` appartiennent à un autre utilisateur, reconstruire l'image avec les bons identifiants (`id -u`, `id -g` dans WSL) :

```bash
HOST_UID=$(id -u) HOST_GID=$(id -g) docker compose up -d --build
```

---

## 9. Arrêt et réinitialisation

```bash
docker compose stop                 # arrêt, données conservées
docker compose down                 # suppression des conteneurs, données conservées
docker compose down -v              # SUPPRIME le volume database_data (base perdue)
```

Après `down -v` : relancer les migrations, les fixtures et le GRANT de la base de test (section 5).

---

## 10. Dépannage

| Symptôme | Piste |
|---|---|
| `docker: command not found` dans WSL | Lancer Docker Desktop sous Windows, vérifier l'intégration WSL |
| `port is already allocated` (8000, 8080, 8025, 1025) | Un autre service occupe le port ; l'arrêter ou modifier le mapping dans `compose.yaml` |
| `php` ne démarre pas, en attente de `database` | `docker compose logs database` : attendre `healthy` (start_period 30 s) |
| `Access denied for user 'app'` sur `app_test` | Refaire le GRANT (section 5) |
| Page sans style | Relancer `tailwind:build` (section 6) |
| Upload refusé (413 ou erreur de taille) | Limite de 10 Mo côté PHP et 12 Mo côté Nginx ; vérifier le fichier |
| Fichiers appartenant à `root` ou non modifiables | Reconstruire avec `HOST_UID` / `HOST_GID` (section 8) |
| Modifications de code non prises en compte | Le code est monté en volume : vérifier `docker compose ps` et le cache OPcache (revalidé à chaque requête en dev) |
| Erreur de schéma Doctrine | `doctrine:schema:update --dump-sql` puis migration (`make:migration`) ; jamais de `--force` |

---

## Points à définir

- Script d'initialisation MariaDB pour les droits de `app` sur `app_test*` (agent `devops`).
- Déploiement réel sur un VPS : procédure rédigée dans `vps-preprod.md`, jamais exécutée (pas de VPS pour l'instant).
