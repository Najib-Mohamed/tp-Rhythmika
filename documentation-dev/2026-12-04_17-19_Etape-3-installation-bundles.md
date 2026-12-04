# Étape 3 — Installation des bundles

- **Date** : 2026-12-04 17:19
- **Branche** : bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | revérification des étapes 0 à 2, orchestration, contrôle de la config Vich/Liip, ajout de `strict_types`, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | installation des 9 paquets, configuration manuelle de Vich et Liip ; lints OK |
| session principale | opus | ajout de `declare(strict_types=1);` dans `src/DataFixtures/AppFixtures.php` et `src/Story/AppStory.php` (fichiers générés par les recettes) |
| verificateur | haiku | lints, PHPUnit, `php -l`, `strict_types` et absence de `float` : **OK** |

**Échecs et reprises** :
- dev-symfony : en mode non interactif, Flex a ignoré les recettes contrib de Vich et Liip (« IGNORING »). Les deux bundles ont été enregistrés et configurés à la main.
- La session principale a corrigé `strict_types`, absent de deux fichiers générés, avant le passage de `verificateur`.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié (régénéré par Flex)
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `config/packages/twig_component.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-04_17-19_Etape-3-installation-bundles.md` — créé

## Résumé des changements

- **Paquets installés** :
  - `easycorp/easyadmin-bundle` 5.10.4
  - `vich/uploader-bundle` 3.0.0
  - `liip/imagine-bundle` 2.19.0
  - `symfony/ux-twig-component` 3.8.0
  - `symfony/ux-live-component` 3.8.1 (`ux-turbo` 3.8.0 était déjà présent)
  - `symfony/workflow` 7.4.24
  - en `--dev` : `doctrine/doctrine-fixtures-bundle` 4.3.1 et `zenstruck/foundry` 2.17.1
- **Configuration de Vich** :
  - `db_driver: orm` ;
  - mapping `products` vers `public/uploads/products` (URI `/uploads/products`) ;
  - namer `SmartUniqueNamer` ;
  - suppression du fichier lors d'une mise à jour ou d'une suppression.
- **Configuration de Liip** :
  - driver `gd` (imagick n'est pas installé dans l'image) ;
  - chargement depuis `public/` et cache dans `public/media/cache` ;
  - filtre `product_thumb` (thumbnail 300x300 outbound, qualité 80) ;
  - routes importées.
- **Workflow** : il n'y a aucun workflow (`workflows: null`). `order_process` sera configuré à l'étape 9.
- **Fichiers non modifiés** :
  - `compose.yaml` et `Dockerfile` : aucune extension manquante ;
  - `.env` ;
  - `.gitignore` : `/public/uploads/` et `/public/media/` étaient déjà ignorés.

## Raison

Étape 3 de `PLAN.md` : disposer de toute la stack de bundles avant le modèle de données (étape 4), le catalogue et le back-office.

## Vérification

- Verdict de `verificateur` : **OK**.
  - `lint:container` OK ; `lint:twig` OK (1 fichier) ; `lint:yaml` OK (32 fichiers).
  - PHPUnit 13.5.1 : « No tests executed! », ce qui est attendu.
  - `php -l` OK sur les deux fichiers générés.
  - `strict_types` présent dans les 4 fichiers de `src/` et `tests/`.
  - Aucun `float` ni `setStatus(` dans le code.
- `debug:router` : routes Liip (`/media/cache/resolve/...`) et Live Component (`/_components/...`).
- Il n'y a aucune route EasyAdmin, ce qui est normal tant qu'il n'y a pas de `DashboardController`.
- `http://localhost:8000` affiche toujours « Welcome to Symfony! ».
- Non vérifié : le fonctionnement réel de Vich et de Liip, faute d'entité et d'image (à tester aux étapes 4 à 6).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » et « À faire ».

## Message de commit proposé

```
feat: installation des bundles (Vich, Liip, EasyAdmin 5, UX Live/Twig Component, Workflow, Fixtures, Foundry) (étape 3)
```
