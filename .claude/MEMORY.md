# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-10** — Branche `modele-donnees`. Étapes 0 à 4 de `PLAN.md` terminées (étapes 0 à 3 : voir les fiches `documentation-dev/` jusqu'au 2026-12-04).
  - Étape 4 : entités `User`, `Category`, `Product`, `Order` (table `orders`), `OrderItem` ; enums `OrderStatus` et `ProductLevel` ; `TimestampableTrait` ; `InsufficientStockException` ; 5 repositories.
  - Migration `Version20261210102222` appliquée et réversible ; `doctrine:schema:validate` OK. Elle crée aussi `messenger_messages` (transport Doctrine de Messenger, conservé).
  - Schéma : `docs/architecture/database-schema.md` ; décision : ADR `docs/architecture/decisions/0001-modele-de-donnees.md`.
  - Constructeurs : `Product(Category, name, slug, description, priceInCents)`, `Category(name, slug)`, `Order(User)`, `User(email, firstName, lastName)`. Stock modifié uniquement par `increaseStock()` / `decrementStock()`.
  - Docker Desktop doit être lancé sous Windows, sinon `docker` est introuvable dans WSL.
  - Aucun test PHPUnit encore (tests des entités à écrire par `testeur`).
  - Prochaine étape : **étape 5** (données de démo, factories et story Foundry, agent `testeur`).

## À faire

- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).

- Famille d'instruments : **percussions** (2026-12-01).
- Public cible : **passionnés de musique et débutants** (2026-12-01).
- Langues de la future traduction : **anglais, néerlandais** ; arabe à confirmer (2026-12-01).
- Emplacement du projet : il **reste sous `/mnt/c/Users/mohan/Desktop/tp-Rhythmika`** (choix de l'utilisateur, 2026-12-04) malgré la recommandation `/home/...` de `CLAUDE.md` — ne plus proposer de le déplacer.
- Modèle de données (ADR 0001, 2026-12-10) : entités `User`, `Category` (type d'instrument, un niveau), `Product`, `Order` (table `orders`), `OrderItem` ; UUIDv7 pour toutes (BINARY(16)) ; montants `INT UNSIGNED` en centimes ; `OrderItem` immuable (`readOnly`, `ON DELETE SET NULL` sur le produit) ; statut via `enumType: OrderStatus` et marking store sur `getMarking()`/`setMarking()`, jamais de `setStatus()` ; dates `datetime_immutable` via `TimestampableTrait`. Ajout validé le 2026-12-10 : `Product::level` (enum `ProductLevel`) et `Product::slug` unique. Détail : `docs/architecture/database-schema.md`.

## Points ouverts

- Langue arabe de la future traduction : à confirmer.
- Modèle de données (ADR 0001) : adresse de livraison et référence lisible de commande (étape 9), verrouillage du stock (étape 10), vérification d'email (étape 7), traduction du contenu.
