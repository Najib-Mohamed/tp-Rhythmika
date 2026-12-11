# Correctif : la modale panier n'affichait que son titre

- **Date** : 2026-12-10 23:05
- **Branche** : modal

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | diagnostic (HTML rendu, appel du composant Live, CSS compilé), correctif, test de non-régression, fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/components/CartPreview.html.twig` — modifié
- `tests/Functional/Component/ComposantsPanierTest.php` — modifié
- `documentation-dev/2026-12-10_23-05_Correctif-modale-panier-vide.md` — créé

## Résumé des changements

- **Cause** : le placeholder du chargement lazy était déclaré dans un `{% block placeholder %}`. Les Live Components attendent une macro `{% macro placeholder(props) %}`.
  - Sur la page, le conteneur lazy restait vide : aucun « Chargement du panier… » n'apparaissait.
  - Au rendu réel, le bloc était affiché devant l'élément racine. La réponse contenait donc deux racines (`<p>` puis `<div>`), et Live ne pouvait pas l'appliquer. La modale ne montrait que son titre.
- **Correctif** : le bloc est remplacé par une macro `placeholder(props)`.
- **Vérifications** :
  - Le HTML de la page contient bien le message de chargement.
  - L'appel POST `/_components/CartPreview` répond 200 avec un seul `<div>` racine.
  - Le CSS de la modale (`open:flex`, `h-dvh`, `max-w-md`) est présent dans le build Tailwind.
- **Non-régression** : `testApercuRenduAvecUnSeulElementRacineSansPlaceholder` vérifie l'absence du placeholder et l'unicité de l'élément racine.

## Raison

Retour de l'utilisateur : à l'ouverture de la modale panier, seul le titre s'affichait.

## Vérification

Pas de passage de `verificateur` : la session principale a lancé elle-même les tests ciblés.
- `ComposantsPanierTest` : 27 tests, 54 assertions OK, avant l'ajout du nouveau test.
- Nouveau test de non-régression : OK.
- `lint:twig` du composant : OK.

Suite complète non relancée (environ 26 min) ; le correctif ne touche qu'un template.

## Mémoire

Inchangée.

## Message de commit proposé

```
fix: placeholder lazy de CartPreview en macro (la modale panier n'affichait que son titre)
```
