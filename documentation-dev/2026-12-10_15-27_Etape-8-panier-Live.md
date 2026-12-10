# Étape 8 — Panier avec Symfony UX Live

- **Date** : 2026-12-10 15:27
- **Branche** : panier

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration (sans `architecte`, jugé inutile vu les règles déjà fixées par CLAUDE.md §4.2), signalement des fichiers non commités (`.env`, `.gitignore`, mémoire), mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | `CartService`, 3 Live Components, page `/panier`, toast, 4 tests fonctionnels |
| testeur | sonnet | 55 tests : unitaires `CartService`, Live Components, protection des requêtes Live |
| verificateur | haiku | verdict OK |

**Échecs et reprises** :
- `dev-symfony` : un premier échec de `PanierTest` venait d'un compteur calculé avant la purge du panier ; `count()` a été corrigé.
- `testeur` : un test HTTP de refus d'une requête Live sans en-têtes a été remplacé par un test unitaire de `LiveComponentSubscriber`, car le `testMode` de Live est actif dans le conteneur de test.

## Fichier(s) modifié(s)

- `src/Service/CartService.php` — créé
- `src/Dto/CartLine.php` — créé
- `src/Repository/ProductRepository.php` — modifié (`findActiveByUuids()`)
- `src/Twig/Components/AddToCartButtonComponent.php` — créé
- `src/Twig/Components/CartCounter.php` — créé
- `src/Twig/Components/CartLiveComponent.php` — créé
- `src/Controller/CartController.php` — créé
- `templates/cart/index.html.twig` — créé
- `templates/components/AddToCartButtonComponent.html.twig` — créé
- `templates/components/CartCounter.html.twig` — créé
- `templates/components/CartLiveComponent.html.twig` — créé
- `templates/_partials/cart_toast.html.twig` — créé
- `templates/_partials/header.html.twig` — modifié
- `templates/_partials/product_card.html.twig` — modifié
- `templates/product/show.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `assets/controllers/cart-toast_controller.js` — créé
- `tests/Functional/PanierTest.php` — créé
- `tests/Unit/Service/CartServiceTest.php` — créé
- `tests/Functional/Component/ComposantsPanierTest.php` — créé
- `tests/Unit/Live/ProtectionRequeteLiveTest.php` — créé
- `PLAN.md` — modifié (étape 8 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **`CartService`** :
  - la session ne contient que `[uuid => quantité]`, sans aucun prix ;
  - quantité plafonnée à min(stock, 99) ;
  - purge des produits inactifs, inconnus ou en rupture ;
  - lignes et sous-total en centimes `int`, chargés en une seule requête.
- **Live Components** :
  - `AddToCartButtonComponent` sur les cartes (quantité 1) et sur la fiche produit (quantité bornée) ;
  - `CartCounter` dans le header, qui écoute `cart:updated` ;
  - `CartLiveComponent` sur `/panier` : +/−, suppression, sous-total en direct, panier vide.
- **Toast** via l'événement navigateur `cart:notify` et un contrôleur Stimulus. Aucun `fetch()`.
- **Bouton « Commander »** provisoire : lien vers `/connexion` pour un anonyme, désactivé pour un utilisateur connecté (à brancher à l'étape 9).
- Le panier survit à la connexion (migration de session testée).

## Raison

L'étape 8 de `PLAN.md` constitue le module Panier du cahier des charges, en Live Components uniquement (CLAUDE.md §4.2).

## Vérification

`verificateur` : **OK**
- `tailwind:build`, lint:container, lint:twig (25 fichiers) et lint:yaml OK ;
- `doctrine:schema:validate` OK ;
- PHPUnit : 140 tests, 328 assertions ;
- aucun float, aucun `fetch(` / `onclick=` / `|raw`, aucun `setStatus` ;
- session du panier limitée à `[uuid => int]` ;
- HTTP : `/`, `/produits`, `/panier` et une fiche produit en 200, produit inactif en 404.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour (panier, consignes pour l'étape 9, tests).

## Message de commit proposé

```
feat: panier en session avec Live Components (ajout, compteur d'en-tête, page /panier, toast) et tests (étape 8)
```
