# Amélioration du CLAUDE.md (/init)

- **Date** : 2026-12-01 14:12
- **Branche** : choix

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Analyse du dépôt (`/init`), compléments ciblés du `CLAUDE.md`, rédaction de la fiche |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `documentation-dev/2026-12-01_14-12_Amelioration-CLAUDE-md.md` — créé

## Résumé des changements

- §1 : référence au cahier des charges (source qui fait foi), à `PLAN.md` (feuille de route) et au `README.md` (choix du stagiaire).
- §2.1 : contrainte WSL2 : projet sous `/home/...`, jamais sous `/mnt/c/...`.
- §2.2 : ajout d'ImportMap aux côtés d'AssetMapper.
- §5 : nouvelle règle 4 regroupant les exigences de sécurité du cahier des charges §5.
- §9 : liste des documents de référence déjà présents.

## Raison

Le `CLAUDE.md` ne citait ni le cahier des charges ni `PLAN.md`, et il omettait des contraintes imposées (sécurité, WSL2).

## Vérification

Sans objet (aucun code modifié).

## Mémoire

Inchangé à ce stade : l'incohérence relevée a été corrigée ensuite (voir fiche `2026-12-01_14-16_Report-decisions-etape-0.md`).

## Message de commit proposé

```
docs: compléter le CLAUDE.md (cahier des charges, WSL2, sécurité)
```
