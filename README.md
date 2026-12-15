# TP-WEB2026-Symfony-With-Claude

Création d'un site d'e-commerce factice sur les instruments de musique pour les 2 classes de Webdev 2026.

[Aller au journal.md](journal.md)

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :

Percussions

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : Présentation d'une famille d'instruments de musique "Percussions". Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Public cible** : Passionnés de musique et débutant.

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps mis en dans des langues étrangères anglais, neerlandais et peut etre arabe

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** : 

En `WSL` sous Windows 11, utilisation d'images Docker

5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). 
- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) → préproduction (GitHub CI) | La production se fera dans un second temps.


## Installation en développement

Prérequis : Docker Desktop lancé sous Windows, WSL2 (voir [PREREQUIS.md](PREREQUIS.md)).

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose exec php php bin/console tailwind:build --minify
```

Adresses : site `http://localhost:8000`, phpMyAdmin `http://localhost:8080`, Mailpit `http://localhost:8025`.

Détail des services, variables, tests et dépannage : [docs/devops/docker-setup.md](docs/devops/docker-setup.md).

Toutes les commandes Symfony, Composer et PHPUnit s'exécutent dans le conteneur `php` : `docker compose exec php <commande>`.

## Documentation

- [Vue d'ensemble de l'architecture](docs/architecture/overview.md) : couches, catalogue, panier, commande, paiement, back-office, sécurité, tests.
- [Schéma de la base de données](docs/architecture/database-schema.md).
- [Décisions d'architecture (ADR)](docs/architecture/decisions/) : [0001 — Modèle de données](docs/architecture/decisions/0001-modele-de-donnees.md), [0002 — Commande et workflow](docs/architecture/decisions/0002-commande-et-workflow.md).
- [Stack Docker de développement](docs/devops/docker-setup.md).

## Comptes de démonstration (développement uniquement)

Créés par les fixtures (`doctrine:fixtures:load`), environnements `dev` et `test` seulement :

| Rôle | Identifiant | Mot de passe |
|---|---|---|
| Administrateur (`ROLE_ADMIN`, back-office `/admin`) | `admin@rhythmika.test` | `password` |
| Client (`ROLE_USER`) | `client@rhythmika.test` | `password` |

Ces comptes ne doivent jamais exister en préproduction ni en production : leurs mots de passe sont publics.

## Tests

```bash
docker compose exec php php bin/phpunit
```

## Qualité du code

```bash
docker compose exec php composer phpstan   # analyse statique (niveau 6)
docker compose exec php composer cs        # contrôle du style, sans modifier
docker compose exec php composer cs:fix    # applique les corrections de style
```
