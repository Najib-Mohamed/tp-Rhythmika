# Déploiement sur le VPS de préproduction

Référence : `compose.prod.yaml`, `docker/caddy/Caddyfile`, `docker/nginx/prod.conf`, `docker/php/Dockerfile` (cibles `prod` et `nginx-prod`), `docker/php/conf.d/prod.ini`, `.env.prod.local.dist`.
Retour : [Docker](docker-setup.md) · [CI](github-actions.md)

> **Statut : documenté et testé en local, jamais déployé** (aucun VPS pour l'instant). Le déploiement réel n'intervient qu'après un passage de `auditeur-securite`.
> **Rappel : il n'y a pas de vraie passerelle de paiement.** Le paiement est factice (`FakePaymentGateway`) ; la boutique de préproduction est une démonstration et ne doit encaisser rien. Avant toute vraie passerelle (Stripe), les points bloquants de `.claude/MEMORY.md` s'appliquent (webhook signé, retrait des routes factices).

## 1. Architecture

```
Internet ──80/443──> caddy (TLS Let's Encrypt, HSTS, compression)
                       └──> nginx (interne : statiques, /uploads/products/, /media/cache/, FastCGI)
                              └──> php (php-fpm, image prod, utilisateur www-data)
                                     ├──> database (MariaDB 11.4.14, aucun port publié)
                                     └──> mailer (Mailpit, aucun port publié, SMTP interne)
```

- **Seul `caddy` publie des ports** (80 et 443). `nginx`, `php`, `database` et `mailer` ne sont joignables que sur le réseau Docker interne `172.30.250.0/24`. phpMyAdmin n'existe pas en préproduction.
- Les en-têtes `X-Forwarded-Proto/For/Host` posés par Caddy traversent nginx jusqu'à PHP (variables `HTTP_X_FORWARDED_*`). Symfony les accepte parce que `REMOTE_ADDR` (le conteneur nginx) appartient à `SYMFONY_TRUSTED_PROXIES=172.30.250.0/24`. Ne **jamais** activer `real_ip` dans nginx : Symfony ne verrait plus l'adresse du proxy.
- Une seule réplique `php` est supposée : les sessions sont des fichiers dans un volume, les verrous (`LOCK_DSN=flock`) sont locaux. Passer à plusieurs répliques exigerait un store de sessions et de verrous partagé (Redis, base).
- `SYMFONY_TRUSTED_HOSTS` est dérivé de `SERVER_NAME` (`^<domaine>$`, les points du domaine servent de métacaractères d'expression régulière : acceptable car Caddy ne route que `SERVER_NAME`).

## 2. Prérequis

| Élément | Détail |
|---|---|
| VPS | Linux 64 bits, 2 Go de RAM minimum, Docker Engine + plugin Compose v2, `git` |
| DNS | Enregistrement `A` (et `AAAA` si IPv6) de `SERVER_NAME` vers l'IP du VPS **avant** le premier démarrage (sinon Let's Encrypt échoue et peut limiter les essais) |
| Pare-feu | Entrant : 22 (SSH, idéalement restreint à vos IP), 80 (nécessaire au défi ACME et à la redirection), 443. Tout le reste fermé. Attention : Docker contourne `ufw` pour les ports publiés ; ne publier que ce que le fichier compose publie |
| Utilisateur | Un utilisateur non root dans le groupe `docker` ; connexion SSH par clé, mot de passe désactivé |
| Code | `git clone` du dépôt sur le serveur (branche ou tag audité) |

## 3. Création de `.env.prod.local`

```bash
cd /srv/rhythmika            # exemple
cp .env.prod.local.dist .env.prod.local
chmod 600 .env.prod.local
```

Variables à renseigner (le fichier est ignoré par git et ne quitte jamais le serveur) :

| Variable | Rôle | Génération |
|---|---|---|
| `APP_SECRET` | Secret Symfony (CSRF, jetons) | `openssl rand -hex 32` |
| `SERVER_NAME` | Domaine public (Caddy, `DEFAULT_URI`, hôtes de confiance) | — |
| `DB_NAME`, `DB_USER` | Base et utilisateur applicatif | `app` / `app` |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | Mots de passe MariaDB (URL-sûrs : insérés dans `DATABASE_URL`) | `openssl rand -hex 24` |
| `MAILER_FROM` | Expéditeur des emails | adresse du domaine |

Le reste est fixé par `compose.prod.yaml` : `APP_ENV=prod`, `APP_DEBUG=0`, `DATABASE_URL`, `MAILER_DSN=smtp://mailer:1025` (envoi `sync`, capturé par Mailpit), `DEFAULT_URI`, `SYMFONY_TRUSTED_PROXIES`, `SYMFONY_TRUSTED_HOSTS`. Aucune valeur par défaut pour les secrets : une variable manquante fait échouer `config` et `up`.

Format : une valeur par ligne, sans guillemets, sans caractère `$`.

Toutes les commandes Compose de la préproduction s'écrivent avec le fichier d'environnement explicite. Alias pratique :

```bash
alias dcp='docker compose --env-file .env.prod.local -f compose.prod.yaml'
```

## 4. Premier déploiement

```bash
dcp config --quiet                 # valide la composition et les variables obligatoires
dcp build                          # images php (cible prod) et nginx (cible nginx-prod)
dcp up -d
dcp ps                             # tous les services « healthy »

dcp exec php php bin/console doctrine:migrations:migrate -n
dcp exec php php bin/console app:load-demo-catalog     # catalogue de démo, sans compte ni commande
dcp exec php php bin/console app:create-admin          # interactif : mot de passe saisi masqué (12 caractères min.)
```

Contrôles obligatoires :

```bash
dcp exec php php bin/console about | grep -E "Environment|Debug"     # prod / false
curl -s -o /dev/null -w "%{http_code}\n" https://<SERVER_NAME>/             # 200
curl -s -o /dev/null -w "%{http_code}\n" https://<SERVER_NAME>/_profiler    # 404
curl -sI https://<SERVER_NAME>/ | grep -iE "strict-transport|x-frame|x-content-type|content-security|referrer|permissions"
dcp ps --format '{{.Service}} {{.Ports}}'                                    # seul caddy affiche des ports publiés
```

`app:load-demo-catalog` refuse de s'exécuter si le catalogue contient déjà des produits. **Ne jamais lancer `doctrine:fixtures:load`** : les fixtures créent les comptes `password` publics et sont refusées hors `dev`/`test`.

Au premier démarrage, le volume `uploads` est initialisé avec les images de démo contenues dans l'image php.

## 5. Mises à jour

```bash
git pull
dcp build
dcp up -d                                                     # recrée php/nginx si l'image a changé
dcp exec php php bin/console doctrine:migrations:migrate -n
dcp exec php php bin/console about | grep -E "Environment|Debug"
```

- Le cache Symfony est **dans l'image** (réchauffé au build) : aucun `cache:clear` à faire, il est remplacé avec le conteneur.
- Les sessions sont dans le volume `sessions` : les utilisateurs restent connectés d'une mise à jour à l'autre.
- Prendre une sauvegarde (section 7) avant toute migration.
- Retour arrière : revenir au commit précédent, `dcp build && dcp up -d`. Une migration déjà appliquée ne se défait pas automatiquement ; prévoir la restauration de la sauvegarde.

## 6. Mailpit par tunnel SSH

Mailpit n'a pas d'authentification et n'est pas publié. Son conteneur a une adresse fixe (`172.30.250.10`) ; depuis votre poste :

```bash
ssh -L 8025:172.30.250.10:8025 utilisateur@serveur
# puis ouvrir http://localhost:8025
```

## 7. Sauvegardes et restauration

Volumes nommés (préfixe = nom du projet, `rhythmika-prod_` par défaut) : `database_data`, `uploads`, `media` (miniatures, régénérables), `sessions`, `caddy_data` (certificats).

Sauvegarde MariaDB (dump logique, sans mot de passe en ligne de commande) :

```bash
dcp exec -T database sh -c 'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --events "$MARIADB_DATABASE"' \
  | gzip > backup-db-$(date +%F).sql.gz
```

Sauvegarde des uploads (la seule donnée non reconstructible hors base) :

```bash
dcp exec -T php tar czf - -C public/uploads products > backup-uploads-$(date +%F).tar.gz
```

Restauration de la base (sur une base vide ou après `DROP DATABASE`/`CREATE DATABASE`) :

```bash
gunzip -c backup-db-AAAA-MM-JJ.sql.gz | dcp exec -T database sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
```

Restauration des uploads : `dcp exec -T php tar xzf - -C public/uploads < backup-uploads-AAAA-MM-JJ.tar.gz`. Stocker les sauvegardes **hors du VPS** (copie chiffrée) ; tester une restauration avant d'en dépendre. Sauvegarder aussi `.env.prod.local` dans un gestionnaire de secrets (pas avec les dumps).

## 8. Rotation des secrets

| Secret | Procédure | Effet |
|---|---|---|
| `APP_SECRET` | Modifier `.env.prod.local`, `dcp up -d php` | Invalide les jetons CSRF et liens signés en cours ; les sessions restent |
| `DB_PASSWORD` | `ALTER USER 'app'@'%' IDENTIFIED BY '...'` via root, puis modifier `.env.prod.local` et `dcp up -d php` | Brève indisponibilité de l'application |
| `DB_ROOT_PASSWORD` | `ALTER USER 'root'@'%'` / `'root'@'localhost'` via le client, puis `.env.prod.local` | Les variables `MARIADB_*` ne s'appliquent qu'à l'initialisation du volume : le changement dans le fichier seul ne modifie pas la base |
| Compte admin | `dcp exec php php bin/console app:create-admin <email> --promote` ou changement du mot de passe depuis l'application | — |

Après toute rotation : vérifier `dcp ps`, la page d'accueil et la connexion ; ne jamais coller de secret dans un ticket, un commit ou un message.

## 9. Exploitation

- Journaux : `dcp logs -f caddy nginx php` (Monolog écrit en JSON sur stderr ; l'audit du back-office est le canal `admin`).
- Redémarrage : `restart: unless-stopped` ; les healthchecks (php, nginx, caddy, database, mailer) sont visibles dans `dcp ps`.
- `dcp down -v` **supprime les volumes (base, uploads, certificats)** : ne jamais l'exécuter en préproduction hors d'une réinitialisation volontaire et sauvegardée.
- Certificats : conservés dans `caddy_data` ; ne pas supprimer ce volume (limites de débit Let's Encrypt).
- Les emails partent en `sync` vers Mailpit : un envoi n'est consultable que par le tunnel SSH.

## 10. Points ouverts

- Pas encore de limiteur de débit sur le paiement factice, ni d'expiration des commandes `pending_payment` (étape 12 de `.claude/MEMORY.md`).
- Passage de l'envoi d'emails en `async` avec un worker `messenger:consume` : à étudier avant une vraie passerelle.
- Aucun scan d'image, pas de supervision externe, pas de sauvegarde automatique (cron) : à mettre en place avant une vraie exploitation.
