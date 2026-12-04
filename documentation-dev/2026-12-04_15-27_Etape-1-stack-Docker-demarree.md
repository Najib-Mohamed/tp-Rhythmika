# Étape 1 — Stack Docker de dev démarrée (WSL2)

- **Date** : 2026-12-04 15:27
- **Branche** : devops

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | état des lieux, orchestration, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| devops | sonnet | création de `.dockerignore` ; build et démarrage de la stack réussis du premier coup ; vérifications OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.dockerignore` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-04_15-27_Etape-1-stack-Docker-demarree.md` — créé

## Résumé des changements

- `.dockerignore` créé : il avait été annoncé dans la fiche du 2026-12-01 mais n'existait pas. Il exclut `.git`, `.claude`, `documentation-dev`, les secrets `.env*.local` / `.env.docker`, `vendor`, `var`, `node_modules`, `public/uploads`, les `*.md` sauf `README.md`, etc. Le contexte de build de `php` étant `./docker/php`, ce fichier sert surtout de garde-fou.
- `docker compose up -d --build` : `database` et `mailer` sont healthy ; `php`, `nginx` et `phpmyadmin` sont up.
- `compose.yaml`, `Dockerfile`, `dev.ini` et la config Nginx n'ont pas été modifiés.
- `PLAN.md` : étape 1 cochée. La case WSL précise que le projet reste sous `/mnt/c` (choix de l'utilisateur).
- `.claude/MEMORY.md` :
  - « Point de reprise » mis à jour ; il était resté au 2026-11-30.
  - Décisions de l'étape 0 reportées (percussions, public, langues) et emplacement du projet ajouté.
  - Points ouverts mis à jour.

## Raison

Le démarrage du 2026-12-01 avait échoué parce que la distro était en WSL1. Elle est maintenant en WSL2 : cette action termine l'étape 1 pour pouvoir passer à l'étape 2.

## Vérification

- Vérifications de `devops` :
  - PHP 8.5.13 avec intl, pdo_mysql, gd, zip et OPcache ; Composer 2.11.3.
  - HTTP 200 sur 8080 (phpMyAdmin) et 8025 (Mailpit).
  - HTTP 404 sur 8000 : normal, il n'y a pas encore de squelette.
  - Le conteneur `php` peut écrire sous `/mnt/c`.
- `docker compose ps` relancé par la session principale : même résultat.
- `verificateur` **non exécutable** : il n'y a encore ni squelette Symfony, ni PHPUnit, ni console.
- Non vérifié : la connexion PHP → MariaDB de bout en bout (à faire à l'étape 2).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions », « Points ouverts ».

## Message de commit proposé

```
chore: démarrage de la stack Docker de dev (étape 1) et ajout de .dockerignore
```
