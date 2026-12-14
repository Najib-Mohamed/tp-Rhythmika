# Étape 11 — Back-office EasyAdmin

- **Date** : 2026-12-14 21:45
- **Branche** : backOffice

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Orchestration, arbitrages par défaut (stock éditable, garde-fous catégories et rôles, remboursement sans remise en stock), suppression de 4 imports inutilisés dans `DashboardController`, rédaction de la fiche et de la mémoire |
| admin-crud | haiku (claude-haiku-5-5) | Tableau de bord + CRUD Catégories, Produits (Vich, prix en centimes), Utilisateurs (sans création ni suppression, sans mot de passe), Commandes (lecture seule) ; lints OK |
| dev-symfony | sonnet | Transitions `ship` / `cancel` / `refund` depuis l'admin (service dédié, verrou, POST + CSRF), `Product::setStock`, `createEntity` sans catégorie factice, garde de suppression de catégorie, protection contre l'auto-rétrogradation, `#[IsGranted]` sur chaque CRUD ; lints OK |
| testeur | sonnet (Sonnet 5.5) | 32 tests (unitaire, intégration, fonctionnels) tous verts ; a révélé et corrigé 2 erreurs 500 bloquantes |
| verificateur | haiku (claude-haiku-5-5) | Lints + suite complète : SUCCÈS |

**Échecs et reprises** : `testeur` a découvert deux bugs laissés par `admin-crud` et non détectés par les lints (`MenuItem::linkToCrud()` inexistant en EasyAdmin 5.10 → 500 sur tout `/admin` ; variable `ea` absente dans le template de champ des lignes de commande → 500 sur le détail d'une commande). Corrigés par `testeur` (correctifs triviaux), validés par `verificateur`.

## Fichier(s) modifié(s)

- `src/Controller/Admin/DashboardController.php` — créé
- `src/Controller/Admin/CategoryCrudController.php` — créé
- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/UserCrudController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Service/Admin/OrderAdminTransitioner.php` — créé
- `src/Exception/OrderTransitionException.php` — créé
- `src/EventSubscriber/Admin/CategoryDeletionGuardSubscriber.php` — créé
- `src/Entity/Product.php` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `templates/admin/dashboard.html.twig` — créé
- `templates/admin/order/items_field.html.twig` — créé
- `templates/admin/order/transition_action.html.twig` — créé
- `tests/Unit/Entity/ProductStockAdminTest.php` — créé
- `tests/Integration/Admin/OrderAdminTransitionerTest.php` — créé
- `tests/Functional/Admin/BackOfficeTest.php` — créé

## Résumé des changements

- `/admin` (route `admin`) : tableau de bord avec compteurs, menu Catalogue / Ventes / Clients, lien de retour au site. `#[IsGranted('ROLE_ADMIN')]` sur le tableau de bord et les 4 CRUD, en plus de l'`access_control` (point I3 de l'audit de l'étape 7).
- Produits : prix en `MoneyField` stocké en centimes, image via `VichImageType`, niveau, statut actif, catégorie, stock éditable (`Product::setStock`, validé par `PositiveOrZero`) ; à la création, catégorie par défaut = première catégorie existante (NEW masqué s'il n'y en a aucune).
- Catégories : suppression masquée et refusée côté serveur (`CategoryDeletionGuardSubscriber`, flash) tant que des produits y sont rattachés.
- Utilisateurs : pas de création ni de suppression, pas de champ mot de passe ; rôles limités à `ROLE_ADMIN` ; un administrateur qui retire son propre `ROLE_ADMIN` le conserve (flash d'avertissement).
- Commandes : lecture seule (lignes détaillées), tri par date décroissante, filtre par statut. Boutons Expédier / Annuler / Rembourser sur le détail, affichés seulement si le workflow les autorise : formulaire POST avec jeton CSRF `admin_order_{transition}_{uuid}`, puis `OrderAdminTransitioner` (liste blanche `ship`, `cancel`, `refund` ; transaction, verrou pessimiste, `can()` revérifié, `apply()` avec contexte `source=admin`). `checkout` et `pay` sont impossibles depuis l'admin. Le remboursement ne remet pas le stock.

## Raison

Étape 11 de `PLAN.md` : back-office réservé à `ROLE_ADMIN`, CRUD produits (avec upload), utilisateurs, commandes en lecture seule avec transitions du workflow `order_process` (jamais de changement de statut manuel).

## Vérification

`verificateur` : **SUCCÈS**. `lint:container`, `lint:twig` (34 fichiers) et `lint:yaml` (34 fichiers) OK. PHPUnit complet : 286 tests, 806 assertions, 0 échec (34 min 35 s). Avant l'étape : 245 tests / 703. Conformité vérifiée : `strict_types` partout, aucun `setStatus` / `setMarking` dans l'admin, aucun `float`.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise (étape 11), À faire (I3 coché, nouveaux points), Décisions (choix par défaut de l'étape 11).

## Message de commit proposé

```
feat: back-office EasyAdmin (étape 11)

Tableau de bord et CRUD catégories, produits, utilisateurs, commandes
en lecture seule ; transitions ship/cancel/refund via le workflow
(POST + CSRF, verrou) ; stock éditable ; garde-fous suppression de
catégorie et auto-rétrogradation ; IsGranted ROLE_ADMIN partout ; tests.
```
