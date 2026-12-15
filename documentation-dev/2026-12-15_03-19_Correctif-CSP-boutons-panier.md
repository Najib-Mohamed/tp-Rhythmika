# Correctif : boutons « Ajouter au panier » inertes sous CSP

- **Date** : 2026-12-15 03:19
- **Branche** : security

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Diagnostic (journaux nginx/Symfony, Edge headless piloté en CDP via PowerShell), correctif, test de non-régression, fiche et mémoire |
| verificateur | haiku (claude-haiku-5-5) | ÉCHEC (PHPStan : `assertSame(1, ->count())` au lieu de `assertCount`), tout le reste vert |
| session principale | opus (claude-opus-5-5) | Correction de l'assertion ; `composer phpstan` OK, `composer cs` OK, test relancé vert |

**Échecs et reprises** : verdict ÉCHEC de `verificateur` sur une règle PHPStan du test ajouté (`phpunit.assertCount`), corrigé par la session principale puis revérifié (PHPStan 0 erreur, CS 0 fichier, test vert).

## Fichier(s) modifié(s)

- `assets/app.js` — modifié
- `assets/controllers.json` — modifié
- `templates/base.html.twig` — modifié
- `tests/Functional/PolitiqueSecuriteContenuTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-15_03-19_Correctif-CSP-boutons-panier.md` — créé

## Résumé des changements

- Symptôme : aucun bouton Live ne fonctionnait (aucune requête `/_components` dans les journaux nginx) depuis l'activation de la CSP de l'étape 12.
- Cause : AssetMapper transforme tout `import '...css'` du JavaScript (`import './styles/app.css'` dans `app.js`, autoimport de `live.min.css` par `ux-live-component`) en entrée d'importmap `data:application/javascript,`. La CSP (`script-src 'self'` + nonce, sans `data:`) refuse ces modules : le graphe de modules `app` échoue entièrement (« Failed to fetch dynamically imported module »), donc ni Stimulus, ni Live, ni Turbo. Confirmé en rejouant le clic avec `Page.setBypassCSP` : tout fonctionne sans CSP.
- Correctif : les deux CSS sont chargés par `<link rel="stylesheet">` dans `base.html.twig` ; import supprimé de `app.js` ; autoimport `live.min.css` à `false` dans `controllers.json`. `data:` n'est pas ajouté à `script-src` (affaiblirait la CSP).
- Non-régression : `testLImportmapNeContientQueDesModulesAutorisesParLaCsp` vérifie que chaque URL de l'importmap commence par `/`.

## Raison

Bug signalé par l'utilisateur ; les tests fonctionnels n'exécutent pas de JavaScript et ne pouvaient pas le détecter.

## Vérification

`verificateur` : lints OK, `composer cs` OK, `PolitiqueSecuriteContenuTest` (17 tests), `tests/Functional/Component` (31), `CatalogueTest` (26) verts ; ÉCHEC PHPStan sur le nouveau test, corrigé puis revérifié : `composer phpstan` 0 erreur, `composer cs` 0 fichier, test vert. Navigateur (Edge headless, CSP active) : catalogue et fiche produit, clic → `POST /_components/AddToCartButtonComponent/add` 200 puis rafraîchissement de `CartCounter` et `CartPreview`, aucune violation CSP ; confirmé par l'utilisateur dans son navigateur. Admin non testé en navigateur.

## Mémoire

`.claude/MEMORY.md` : règle « jamais d'import CSS depuis le JS » ajoutée au point de reprise ; recette CSP partiellement faite.

## Message de commit proposé

```
fix: boutons du panier inertes sous CSP (CSS importés depuis le JS)

AssetMapper changeait les imports CSS en modules data: refusés par la
CSP, ce qui bloquait tout l'importmap. CSS chargés par <link>, test de
non-régression sur l'importmap.
```
