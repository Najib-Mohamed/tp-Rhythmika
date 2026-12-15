# CI GitHub Actions

Référence : `.github/workflows/ci.yml`.
Retour : [Docker](docker-setup.md) · [VPS de préproduction](vps-preprod.md)

La CI joue le rôle d'**environnement de préproduction automatisé** : elle vérifie la qualité du code, rejoue les migrations sur une base éphémère, exécute les tests et s'assure que l'image de production se construit. Elle ne déploie rien (pas encore de VPS) et n'utilise **aucun secret GitHub**.

## Déclencheurs

| Événement | Effet |
|---|---|
| `push` (toute branche) | Exécute les deux jobs |
| `pull_request` | Exécute les deux jobs sur la fusion simulée |

Seuls ces deux déclencheurs existent : pas de `pull_request_target`, pas de `workflow_dispatch`, pas de planification. Une exécution en cours est annulée par un nouveau push sur la même référence (`concurrency` + `cancel-in-progress`).

## Jobs

### `qualite-tests` (timeout 30 min)

Service : `mariadb:11.4.14` (même patch que le dev), avec healthcheck ; identifiants jetables en clair dans le fichier (base détruite avec le job).

Étapes, dans l'ordre :

1. PHP 8.5 (`intl`, `pdo_mysql`, `gd`, `zip`, `mbstring`, `ctype`, `iconv`), cache Composer.
2. `composer validate --strict`, `composer install` (les scripts automatiques lancent `cache:clear`, `assets:install`, `importmap:install`), `composer audit`.
3. `cache:warmup --env=dev` (PHPStan lit le conteneur compilé dev).
4. `lint:container`, `lint:twig templates/`, `lint:yaml config/`.
5. `composer cs` (PHP-CS-Fixer en lecture seule) puis `composer phpstan` (niveau 6).
6. Base de test : `doctrine:database:create --env=test --if-not-exists`, `doctrine:migrations:migrate -n --env=test`, `doctrine:schema:validate --env=test` (migrations et mapping doivent être synchrones).
7. `tailwind:build` (binaire mis en cache dans `var/tailwind`), nécessaire aux tests fonctionnels qui rendent les pages.
8. `php bin/phpunit`.

### `build-prod` (timeout 30 min)

1. `composer install --no-dev --classmap-authoritative`, avec `APP_ENV=prod`, `APP_DEBUG=0` et un `APP_SECRET` factice (`ci-build-only-not-a-secret`, sert uniquement à amorcer le noyau).
2. `cache:warmup`, `lint:container --env=prod`, `tailwind:build --minify`, `asset-map:compile`.
3. `docker build --target prod` (image PHP) et `--target nginx-prod` (image Nginx) : **sans push, sans registre, sans secret**.
4. `docker compose -f compose.prod.yaml config --quiet` avec un fichier d'environnement factice (valide la composition et les variables obligatoires).
5. `caddy validate` sur `docker/caddy/Caddyfile`.

## Sécurité du workflow

- `permissions: contents: read` au niveau du workflow : le `GITHUB_TOKEN` ne peut rien écrire.
- Actions **épinglées par SHA de commit** (le tag est indiqué en commentaire). Provenance : `git ls-remote --tags` sur chaque dépôt (SHA du commit, tag annoté déréférencé avec `^{}`).

  | Action | Version | SHA |
  |---|---|---|
  | `actions/checkout` | v7.0.1 | `3d3c42e5aac5ba805825da76410c181273ba90b1` |
  | `shivammathur/setup-php` | 2.40.0 | `eb7c497e18156a6bbabfef1d3a82760b9eda3962` |
  | `actions/cache` | v6.1.0 | `55cc8345863c7cc4c66a329aec7e433d2d1c52a9` |

- `persist-credentials: false` au checkout (le jeton n'est pas laissé dans `.git`).
- Pas de `pull_request_target` : le code d'une PR externe ne s'exécute jamais avec des secrets (il n'y en a d'ailleurs aucun).
- Les identifiants de la base de CI sont jetables et n'ont aucun lien avec la préproduction.
- Images de service épinglées au patch (`mariadb:11.4.14`).

Mettre à jour un SHA : relever le nouveau tag (`git ls-remote --tags https://github.com/<owner>/<repo>`), reprendre le SHA du **commit** (ligne `^{}` pour un tag annoté), remplacer SHA et commentaire ensemble.

## Lire un échec

| Étape en échec | Cause probable | Reproduire en local |
|---|---|---|
| `composer validate` | `composer.lock` désynchronisé de `composer.json` | `docker compose exec php composer update --lock` |
| `composer audit` | Faille connue dans une dépendance | `docker compose exec php composer audit` |
| `lint:container` / `lint:twig` / `lint:yaml` | Service mal câblé, Twig ou YAML invalide | commandes de `docker-setup.md` §3 |
| `composer cs` | Style non conforme (le diff est affiché) | `composer cs:fix` puis recommit |
| `composer phpstan` | Erreur de typage ; le cache dev doit être chaud | `docker compose exec php composer phpstan` |
| Migrations / `schema:validate` | Migration manquante ou incohérente avec le mapping | `make:migration`, jamais `schema:update --force` |
| PHPUnit | Test en échec ; l'ordre des tests ne doit pas compter | `docker compose exec php php bin/phpunit --filter ...` |
| `docker build --target prod` | Dépendance de prod manquante (paquet en `require-dev` utilisé en prod), asset non compilable | `docker build -f docker/php/Dockerfile --target prod .` |
| `compose config` | Variable obligatoire ajoutée à `compose.prod.yaml` mais absente du fichier factice du workflow | mettre à jour l'étape et `.env.prod.local.dist` |

Le journal de chaque étape est dans l'onglet Actions ; relancer un job (« Re-run ») ne change rien à un échec déterministe.

## Limites connues

- Pas de déploiement automatique : la mise en préproduction est manuelle (voir [vps-preprod.md](vps-preprod.md)) et suit un passage de `auditeur-securite`.
- Pas de scan de l'image (Trivy ou équivalent) ni de renouvellement automatique des SHA (Dependabot) : améliorations possibles.
