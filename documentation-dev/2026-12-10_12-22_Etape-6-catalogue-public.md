# Étape 6 — Catalogue public

- **Date** : 2026-12-10 12:22
- **Branche** : Catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration, report de l'intégration du design (choix de l'utilisateur), mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | layout, pages accueil, catalogue et fiche produit, services, DTO, formatage des prix, miniatures, CSS neutre |
| testeur | sonnet | base de test `app_test`, 15 tests fonctionnels et 6 tests unitaires de pagination |
| verificateur | haiku | verdict OK |

**Échecs et reprises** :
- `doctrine:database:create --env=test` refusé (erreur 1044). `testeur` a donné à `app` les droits sur `app_test` et `app_test%` via le compte root du conteneur `database` (dev local uniquement, aucune configuration modifiée).
- Deux bugs corrigés en cours de route par `dev-symfony` : collision de la variable Twig `filter`, et `strrev` qui cassait l'espace insécable dans `PriceFormatter`.

## Fichier(s) modifié(s)

- `src/Controller/HomeController.php` — créé
- `src/Controller/CatalogController.php` — créé
- `src/Controller/ProductController.php` — créé
- `src/Dto/CatalogFilter.php` — créé
- `src/Service/CatalogService.php` — créé
- `src/Service/PriceFormatter.php` — créé
- `src/Twig/Extension/PriceExtension.php` — créé
- `src/Twig/Components/CategoryNav.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/CategoryRepository.php` — modifié
- `config/packages/liip_imagine.yaml` — modifié (filtre `product_large`)
- `templates/base.html.twig` — modifié
- `templates/_partials/header.html.twig` — créé
- `templates/_partials/flashes.html.twig` — créé
- `templates/_partials/footer.html.twig` — créé
- `templates/_partials/product_image.html.twig` — créé
- `templates/_partials/product_card.html.twig` — créé
- `templates/_partials/product_grid.html.twig` — créé
- `templates/_partials/pagination.html.twig` — créé
- `templates/components/CategoryNav.html.twig` — créé
- `templates/home/index.html.twig` — créé
- `templates/catalog/index.html.twig` — créé
- `templates/product/show.html.twig` — créé
- `templates/bundles/TwigBundle/Exception/error404.html.twig` — créé
- `assets/styles/app.css` — modifié
- `tests/Unit/Service/PriceFormatterTest.php` — créé
- `tests/Unit/Service/CatalogServiceTest.php` — créé
- `tests/Functional/CatalogueTest.php` — créé
- `PLAN.md` — modifié (étape 6 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Routes :
  - `/` : accueil avec catégories, nouveautés et sélection Débutant ;
  - `/produits` : produits actifs, filtres `categorie` et `niveau` via `#[MapQueryString]` et un DTO `readonly`, pagination à 12 par page ;
  - `/categorie/{slug}` : 301 vers le catalogue filtré ;
  - `/produit/{uuid}` : `#[MapEntity]` avec `Requirement::UUID`, 404 si le produit est inactif ou inconnu.
- Contrôleurs maigres : les requêtes sont dans les repositories, la logique de lecture dans `CatalogService`.
- `PriceFormatter` formate les centimes en « 1 299,00 € » par arithmétique entière, sans float. Il est exposé par le filtre Twig `price`.
- Miniatures LiipImagine (`product_thumb`, `product_large`), avec un placeholder si l'image est absente.
- **Aucun design intégré** (choix de l'utilisateur, nouveau design en préparation) : HTML sémantique avec classes BEM simples, et `app.css` neutre et jetable.

## Raison

L'étape 6 de `PLAN.md` constitue le module Catalogue du cahier des charges (liste, détail, miniatures, URL avec UUID, contrôleurs maigres), première partie visible du site.

## Vérification

`verificateur` : **OK**
- lint:container, lint:twig (13 fichiers) et lint:yaml OK ;
- `doctrine:schema:validate` OK ;
- PHPUnit : 47 tests, 94 assertions ;
- HTTP : `/` 200, `/produits` 200, `/produit/abc` 404 ;
- aucun float, aucun `fetch(` dans le code du projet, aucune requête Doctrine dans les contrôleurs.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » réécrit ;
- « À faire » : ajout du script d'initialisation MariaDB pour la base de test.

## Message de commit proposé

```
feat: catalogue public (accueil, liste filtrée paginée, fiche produit) et tests fonctionnels (étape 6)

- CatalogService, DTO CatalogFilter, PriceFormatter (filtre Twig price), composant CategoryNav
- layout et partials Twig sans design, CSS neutre
- miniatures LiipImagine product_thumb / product_large
- 21 nouveaux tests (15 fonctionnels sur app_test)
```
