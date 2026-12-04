# Étape 2 — Squelette Symfony 7.4 LTS webapp

- **Date** : 2026-12-04 15:49
- **Branche** : devops

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, contrôle de la page d'accueil, ajout de `strict_types`, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | génération du squelette 7.4.25 `webapp` dans le conteneur `php`, configuration `.env`, vérifications OK |
| verificateur | haiku | lints et PHPUnit OK ; signale l'absence de `declare(strict_types=1);` dans `src/Kernel.php` |
| session principale | opus | correction de `strict_types` (`src/Kernel.php`, `tests/bootstrap.php`), puis contrôle : `php -l`, `lint:container` et `phpunit` OK |

**Échecs et reprises** :
- verificateur : écart de conformité (`strict_types` manquant dans le code généré) → corrigé directement par la session principale (deux lignes), puis revérifié.
- Hors agents : un commit utilisateur (`1769548`) a eu lieu pendant la génération. Il contient une partie du squelette sous un message de l'étape 1. Réécriture de l'historique proposée à l'utilisateur.

## Fichier(s) modifié(s)

- `composer.json` — créé
- `composer.lock` — créé
- `symfony.lock` — créé
- `importmap.php` — créé
- `phpunit.dist.xml` — créé
- `.env` — créé
- `.env.dev` — créé
- `.env.test` — créé
- `.editorconfig` — créé
- `.gitignore` — modifié
- `bin/console` — créé
- `bin/phpunit` — créé
- `config/` (packages, routes, `bundles.php`, `services.yaml`, `preload.php`, `reference.php`) — créé (Flex)
- `src/Kernel.php` — créé (Flex), puis modifié (`strict_types`)
- `tests/bootstrap.php` — créé (Flex), puis modifié (`strict_types`)
- `public/index.php` — créé
- `templates/base.html.twig` — créé
- `assets/` (`app.js`, `controllers/`, `styles/`, `vendor/`) — créé (Flex)
- `migrations/`, `translations/`, `src/Controller/`, `src/Entity/`, `src/Repository/` — créés (vides)
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-04_15-49_Etape-2-squelette-Symfony.md` — créé

## Résumé des changements

- **Génération dans le conteneur `php`** :
  - `composer create-project symfony/skeleton:"7.4.*"` dans `/tmp/sf` ;
  - `composer config --json extra.symfony.docker false`, pour que Flex ne génère ni `compose.yaml` ni `compose.override.yaml` ;
  - `composer require webapp` ;
  - copie à la racine, sans le `.gitignore` ni le `LICENSE` du squelette.
- **Fichiers existants** : aucun n'a été écrasé. `compose.yaml`, `docker/`, la documentation et `.claude/` sont intacts.
- **`.env`** :
  - `DATABASE_URL=mysql://app:…@database:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4`, une valeur de dev aussi injectée par `compose.yaml` ;
  - `MAILER_DSN=smtp://mailer:1025` ;
  - pas de `.env.local` : il n'est pas nécessaire pour l'instant.
- **`.gitignore`** : l'existant est conservé, avec en plus `/assets/vendor/` et `/config/secrets/prod/prod.decrypt.private.php`.
- **`strict_types`** : `declare(strict_types=1);` ajouté dans `src/Kernel.php` et `tests/bootstrap.php`. Les fichiers régénérés par Flex (`bundles.php`, `reference.php`, `importmap.php`) restent tels quels.

## Raison

Étape 2 de `PLAN.md` : disposer d'un squelette Symfony 7.4 LTS connecté à MariaDB et à Mailpit avant d'installer les bundles (étape 3).

## Vérification

- Verdict de `verificateur` : **OK**.
  - `lint:container` OK ; `lint:twig` OK (1 fichier) ; `lint:yaml` OK (24 fichiers).
  - PHPUnit 13.5.1 : « No tests executed! », ce qui est attendu.
- Après la correction de `strict_types`, la session principale a relancé `php -l`, `lint:container` et `phpunit` : OK.
- `dev-symfony` a aussi vérifié :
  - `bin/console about` OK ;
  - `dbal:run-sql "SELECT 1"` renvoie 1 ;
  - `.env.local` est ignoré par git.
- `http://localhost:8000` affiche « Welcome to Symfony! ». Le statut HTTP est 404, ce qui est normal en dev tant qu'il n'y a pas de route.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » et « À faire ».

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS webapp connecté à MariaDB et Mailpit (étape 2)
```
