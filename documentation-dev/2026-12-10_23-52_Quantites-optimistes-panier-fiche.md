# Mise à jour instantanée des quantités (panier et fiche produit)

- **Date** : 2026-12-10 23:52
- **Branche** : modal

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | diagnostic (aller-retour serveur à chaque clic, site lent sous /mnt/c), relecture des contrôleurs JS (format des prix aligné sur `PriceFormatter`), fiche |
| dev-symfony | sonnet (Sonnet 5.5) | contrôleurs Stimulus `quantity-stepper` et `cart-quantity`, action Live `setQuantity`, suppression de `increment` et `decrement`, adaptation des tests ; OK |
| verificateur | haiku (Haiku 5.5) | suite complète, lints, asset-map, aucun `fetch()` ; verdict OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `assets/controllers/quantity-stepper_controller.js` — créé
- `assets/controllers/cart-quantity_controller.js` — créé
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `tests/Functional/Component/ComposantsPanierTest.php` — modifié
- `documentation-dev/2026-12-10_23-52_Quantites-optimistes-panier-fiche.md` — créé

## Résumé des changements

- **Fiche produit** : le stepper fonctionne entièrement côté client (`quantity-stepper`).
  - Il pilote un champ `<input type="number" data-model="norender|quantity">`, borné entre 1 et le stock, avec boutons désactivés aux bornes et saisie clavier possible.
  - Aucune requête n'est faite avant « Ajouter au panier ». `clampQuantity` borne toujours la quantité côté serveur.
  - Les actions `increment` et `decrement` sont supprimées.
- **Page panier** : mise à jour optimiste (`cart-quantity`) du chiffre, du total de ligne, du sous-total et du nombre d'articles, à partir de data-attributs en centimes.
  - Le format reproduit `PriceFormatter` (U+202F pour les milliers, U+00A0 avant €).
  - L'action Live `setQuantity(id, quantity)` est envoyée une seule fois par ligne, 400 ms après le dernier clic, via `getComponent(...).action()` (aucun `fetch()`).
  - Côté serveur, la quantité est bornée (1 à 99, puis au stock) ; une ligne inconnue est ignorée ; l'action émet `cart:updated`.
  - Les clics encore en attente sont réappliqués après un rendu serveur, et envoyés au `disconnect`.
- **Tests** : les tests `increment` / `decrement` sont remplacés par des tests de `setQuantity` (bornes, id inconnu, sous-total, événement) et de `add` avec une quantité écrite dans le modèle.

## Raison

Retour de l'utilisateur : le chiffre de quantité ne se mettait pas à jour immédiatement. Chaque clic attendait l'aller-retour serveur, de 5 à 20 s en dev sous /mnt/c, et les actions Live s'empilaient.

## Vérification

Verdict de `verificateur` : **OK**.
- PHPUnit : 254 tests, 729 assertions, 0 échec. Cette suite couvre aussi la modale panier et son correctif placeholder, que le verdict précédent n'avait vérifiés qu'en ciblé.
- `lint:container`, `lint:twig` et `lint:yaml` : OK.
- Les 3 contrôleurs Stimulus sont présents dans l'asset-map ; aucun `fetch()`.

Le JavaScript n'est pas couvert par PHPUnit et reste à contrôler dans le navigateur.

## Mémoire

Inchangée.

## Message de commit proposé

```
feat: mise à jour optimiste des quantités du panier et de la fiche produit (Stimulus, action Live setQuantity)
```
