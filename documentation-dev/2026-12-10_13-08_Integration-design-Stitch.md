# Intégration du design Stitch (Tailwind v4 sans Node)

- **Date** : 2026-12-10 13:08
- **Branche** : main au moment d'écrire la fiche. Le travail a été commité par l'utilisateur sur la branche `design` (commit 9b09acc « ajout du design »), qui n'est pas encore fusionnée.

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | analyse des 10 maquettes Stitch, choix de Tailwind bundle (recommandé, pour la fidélité au design), copies allégées des maquettes dans le scratchpad, mise à jour de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | installation de Tailwind v4, conversion des tokens en `@theme`, habillage du layout, de l'accueil, du catalogue, de la fiche produit, des flashs et de la 404 ; filtre `prixMax` ; composants réutilisables ; 15 tests |
| verificateur | haiku | verdict OK, 61 tests (voir ci-dessous) |

**Échecs et reprises** :
- Le `verificateur` attendait 62 tests et en a compté 61. L'écart est expliqué : `dev-symfony` a retiré un cas paramétré (`prixMax=19.5`), qui déclenchait une dépréciation interne de PHP 8.5 dans le sérialiseur Symfony.
- Le `verificateur` a créé un fichier temporaire `/tmp/x.css` hors du scratchpad : la session principale l'a supprimé.

## Fichier(s) modifié(s)

- `composer.json` — modifié (`symfonycasts/tailwind-bundle`)
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `config/packages/symfonycasts_tailwind.yaml` — créé (binaire v4.3.5)
- `config/packages/liip_imagine.yaml` — modifié (filtre `product_card` 640x480)
- `assets/styles/app.css` — modifié (`@theme` reprenant les tokens Stitch, `@plugin "@tailwindcss/forms"`)
- `assets/app.js` — modifié
- `assets/controllers/mobile-menu_controller.js` — créé
- `assets/controllers/filter-form_controller.js` — créé
- `assets/controllers/flash_controller.js` — créé
- `src/Dto/CatalogFilter.php` — modifié (`prixMax`, catégorie vide traitée comme null)
- `src/Dto/FeaturedCategory.php` — créé
- `src/Repository/ProductRepository.php` — modifié (filtre de budget)
- `src/Repository/CategoryRepository.php` — modifié (`findFeatured()`)
- `src/Service/CatalogService.php` — modifié
- `src/Controller/HomeController.php` — modifié
- `src/Controller/CatalogController.php` — modifié
- `src/Twig/Components/CategoryNav.php` — supprimé
- `templates/components/CategoryNav.html.twig` — supprimé
- `templates/components/Button.html.twig` — créé
- `templates/components/Badge.html.twig` — créé
- `templates/components/HeaderLink.html.twig` — créé
- `templates/_partials/section_header.html.twig` — créé
- `templates/base.html.twig` — modifié
- `templates/_partials/header.html.twig` — modifié
- `templates/_partials/footer.html.twig` — modifié
- `templates/_partials/flashes.html.twig` — modifié
- `templates/_partials/pagination.html.twig` — modifié
- `templates/_partials/product_card.html.twig` — modifié
- `templates/_partials/product_grid.html.twig` — modifié
- `templates/_partials/product_image.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/catalog/index.html.twig` — modifié
- `templates/product/show.html.twig` — modifié
- `templates/bundles/TwigBundle/Exception/error404.html.twig` — modifié
- `tests/Functional/CatalogueTest.php` — modifié (9 tests ajoutés)
- `tests/Unit/Dto/CatalogFilterTest.php` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Les maquettes Google Stitch (10 écrans dans `design/`, ignoré par git) partagent une même config Tailwind. Elle a été reprise à l'identique en Tailwind v4 (`@theme`) avec `symfonycasts/tailwind-bundle`, sans Node.js et sans le CDN de prototypage.
- Pages habillées :
  - layout : header, footer, menu mobile via Stimulus ;
  - accueil : bannière, 3 catégories mises en avant avec le nombre réel de produits, nouveautés, spécial débutants ;
  - catalogue : filtres catégorie, niveau et budget, soumis automatiquement via Stimulus, sans fetch ;
  - fiche produit ;
  - toasts de flash et page 404.
- Les vraies données remplacent les textes de démo des maquettes.
- Écarts volontaires :
  - bannière en motif CSS, au lieu de l'image Google distante ;
  - paliers de budget adaptés aux prix réels ;
  - Connexion, Inscription, Panier et « Ajouter au panier » stylés mais inactifs jusqu'aux étapes 7 et 8 ;
  - liens sociaux factices retirés.
- Composants réutilisables pour les étapes 7 à 10 : `Button`, `Badge`, `HeaderLink`, `section_header`.

## Raison

L'utilisateur veut que le site reproduise fidèlement son design Stitch. Tailwind bundle garde ses classes et ses tokens tels quels, tout en respectant la règle « zéro Node.js » d'AssetMapper.

## Vérification

`verificateur` : **OK**
- `tailwind:build`, lint:container, lint:twig (16 fichiers) et lint:yaml OK ;
- `doctrine:schema:validate` OK ;
- PHPUnit : 61 tests, 128 assertions, aucune dépréciation ;
- aucun float, aucun `fetch(`, aucun `onclick=`, aucun CDN Tailwind, aucune requête Doctrine dans les contrôleurs ;
- HTTP : `/`, `/produits`, `?prixMax=200` et `?categorie=` en 200, `/produit/abc` en 404 ;
- la CSS compilée est servie et contient les utilitaires personnalisés.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » réécrit ;
- « Décisions » : intégration du design.

## Message de commit proposé

Le travail est déjà commité sur `design` (9b09acc). Pour cette fiche et la mémoire :

```
docs: fiche d'intégration du design Stitch et mise à jour de la mémoire
```
