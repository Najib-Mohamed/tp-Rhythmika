# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-04** — Branche `devops`. Étapes 0, 1 et 2 de `PLAN.md` terminées.
  - Stack Docker démarrée sous WSL2 : PHP 8.5.13, Composer 2.11.3, MariaDB 11.4 et Mailpit.
  - Squelette Symfony 7.4.25 LTS `webapp` en place : `http://localhost:8000` affiche « Welcome to Symfony! ».
  - Connexion à MariaDB vérifiée (`dbal:run-sql "SELECT 1"`, base `app`). `MAILER_DSN=smtp://mailer:1025`.
  - Les recettes Docker de Flex sont désactivées (`extra.symfony.docker: false`) pour ne pas écraser notre `compose.yaml`.
  - `declare(strict_types=1);` ajouté à `src/Kernel.php` et `tests/bootstrap.php`.
  - Lints OK. PHPUnit 13.5.1 : aucun test pour l'instant.
  - Prochaine étape : **étape 3** (installation des bundles).
  - Point en attente côté git : `assets/vendor/` a été commité avant d'être ignoré ; l'utilisateur doit lancer `git rm -r --cached assets/vendor`.

## À faire

- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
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

## Points ouverts

- Langue arabe de la future traduction : à confirmer.
