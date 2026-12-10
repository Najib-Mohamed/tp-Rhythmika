# Étape 5 — Données de démo

- **Date** : 2026-12-10 11:50
- **Branche** : demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| testeur | sonnet | factories et story Foundry, images placeholder, `.gitignore`, 20 tests unitaires du domaine |
| verificateur | haiku | verdict OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/UserFactory.php` — créé
- `src/Factory/OrderFactory.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `.gitignore` — modifié
- `public/uploads/products/demo-baguettes-accessoires.jpg` — créé
- `public/uploads/products/demo-batteries-acoustiques.jpg` — créé
- `public/uploads/products/demo-batteries-electroniques.jpg` — créé
- `public/uploads/products/demo-caisses-claires.jpg` — créé
- `public/uploads/products/demo-cymbales.jpg` — créé
- `public/uploads/products/demo-percussions-a-main.jpg` — créé
- `public/uploads/products/demo-percussions-orchestre.jpg` — créé
- `tests/Unit/Enum/OrderStatusTest.php` — créé
- `tests/Unit/Entity/Fabrique.php` — créé (utilitaire de construction pour les tests)
- `tests/Unit/Entity/CategoryTest.php` — créé
- `tests/Unit/Entity/OrderItemTest.php` — créé
- `tests/Unit/Entity/OrderTest.php` — créé
- `tests/Unit/Entity/ProductTest.php` — créé
- `tests/Unit/Entity/UserTest.php` — créé
- `PLAN.md` — modifié (étape 5 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Factories Foundry 2.17 avec `instantiateWith()`, car les constructeurs ont des arguments obligatoires. Le stock passe par `increaseStock()`, les lignes de panier par `Order::addItem()`, et les mots de passe sont hachés par `UserPasswordHasherInterface`.
- `AppStory` crée :
  - 7 catégories de percussions ;
  - 36 produits de vraies marques (Pearl, Tama, Roland, Zildjian, Meinl, Vic Firth, Schlagwerk, LP…), avec des niveaux variés, 7 en rupture de stock et 4 inactifs ;
  - 7 utilisateurs, dont `admin@rhythmika.test` (ROLE_ADMIN) et `client@rhythmika.test`, mot de passe `password` ;
  - 3 paniers à l'état `cart`.
- 7 images placeholder générées avec GD, une par catégorie. Le `.gitignore` les rend versionnables, et les vrais uploads restent ignorés.
- Premiers tests unitaires : OrderStatus, snapshot OrderItem, Order::addItem, Product::decrementStock, User et UUIDv7.

## Raison

L'étape 5 de `PLAN.md` fournit un catalogue réaliste pour développer et démontrer le front (étape 6) et la suite. Les tests sécurisent les règles métier du modèle.

## Vérification

`verificateur` : **OK**
- lint:container, lint:twig et lint:yaml OK ;
- `doctrine:schema:validate` OK ;
- `doctrine:fixtures:load -n` OK ;
- PHPUnit : 20 tests, 45 assertions, OK ;
- `strict_types` présent partout ;
- aucun float, aucun mot de passe en clair, aucun `setStatus` ;
- `git check-ignore` conforme.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » réécrit (étape 5 terminée, design attendu pour l'étape 6).

## Message de commit proposé

```
feat: données de démo Foundry (catalogue percussions, comptes, paniers) et premiers tests unitaires (étape 5)

- factories Category, Product, User, Order et AppStory
- images placeholder public/uploads/products/demo-*.jpg (exception dans .gitignore)
- 20 tests unitaires du domaine
```
