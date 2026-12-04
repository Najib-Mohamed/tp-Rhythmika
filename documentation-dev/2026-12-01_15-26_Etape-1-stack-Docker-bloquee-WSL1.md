# Étape 1 — Stack Docker de dev (écrite, démarrage bloqué par WSL1)

- **Date** : 2026-12-01 15:26
- **Branche** : devops

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, mise à jour de la mémoire |
| devops | sonnet | écriture de la stack Docker ; build de l'image php réussi ; démarrage impossible (distro WSL1) |

**Échecs et reprises** :
- devops : premier build php en échec (`opcache` intégré au cœur en PHP 8.5, plus installable via `docker-php-ext-install`) → retiré de la liste, build OK au second essai.
- devops : création du conteneur `php` impossible (`stat /run/guest-services/distro-services/ubuntu.sock: no such file or directory`) — le distro `Ubuntu` est en **WSL1** (noyau `4.4.0-19041-Microsoft`), Docker Desktop ne peut pas monter un dossier d'un distro WSL1. Non résolu : conversion WSL2 laissée à la décision de l'utilisateur.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/conf.d/dev.ini` — créé
- `docker/nginx/default.conf` — créé
- `.dockerignore` — créé
- `.gitignore` — modifié (ajout de `.env.docker`)

## Résumé des changements

- `compose.yaml` : `nginx` (nginx:1.27-alpine, 8000→80), `php` (build php:8.5-fpm), `database` (mariadb:11.4, volume `database_data`, healthcheck), `phpmyadmin` (phpmyadmin:5, 8080), `mailer` (axllent/mailpit, 8025/1025). `php` et `phpmyadmin` attendent `database` en `service_healthy`. Identifiants de dev par défaut, surchargeables par variables d'environnement.
- Dockerfile php : intl, pdo_mysql, gd (freetype/jpeg/webp), zip, git, unzip, Composer 2 ; utilisateur `app` aligné sur `HOST_UID`/`HOST_GID` (défaut 1000).
- `dev.ini` : memory_limit 512M, upload 10M, post 12M, timezone Europe/Brussels, opcache.
- Nginx : front controller `public/index.php` seul, autres `.php` en 404, `client_max_body_size 12M`.

## Raison

Étape 1 de `PLAN.md` : disposer de la stack Docker de dev avant de générer le squelette Symfony (étape 2).

## Vérification

`docker compose config -q` : OK. `verificateur` **non exécutable** (stack non démarrée, aucun squelette Symfony) — à revérifier après passage en WSL2 : `docker compose up -d --build`, `docker compose ps`, `php -v`/`php -m`, `composer --version`, `curl -I` sur 8080/8025.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Points ouverts » (WSL1 → WSL2, Mailpit non épinglé).

## Message de commit proposé

```
feat: ajout de la stack Docker de dev (compose, php 8.5-fpm, nginx, MariaDB, Mailpit)
```
