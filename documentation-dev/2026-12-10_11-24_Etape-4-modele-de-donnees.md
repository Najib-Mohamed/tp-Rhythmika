# Étape 4 — Modèle de données

- **Date** : 2026-12-10 11:24
- **Branche** : modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration, ajout de `level` et `slug` dans la doc, contrôle du mapping, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| architecte | opus | conception du schéma, création de `Category` tranchée, ADR 0001, plan d'implémentation |
| dev-symfony | sonnet | entités, enums, trait, exception et repositories ; ajout de `Product::level` et `Product::slug` validés par l'utilisateur |
| migrations | sonnet | migration générée du premier coup, SQL conforme, appliquée, réversibilité testée |
| verificateur | haiku | verdict OK |

**Échecs et reprises** : `dev-symfony` n'a pas pu vérifier son code, car Docker Desktop n'était pas lancé (`docker` introuvable dans WSL). La session principale a lancé `doctrine:mapping:info` et `lint:container` (OK) une fois Docker démarré par l'utilisateur.

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Enum/ProductLevel.php` — créé
- `src/Exception/InsufficientStockException.php` — créé
- `src/Entity/Trait/TimestampableTrait.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `migrations/Version20261210102222.php` — créé
- `PLAN.md` — modifié (étape 4 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Modèle à 5 entités. L'UUIDv7 (BINARY(16)) est la clé primaire partout. Les montants sont en centimes, en `INT UNSIGNED`.
- Ajout d'une entité `Category` (type d'instrument, un seul niveau), décidée dans l'ADR 0001.
- Ajouts validés par l'utilisateur : `Product::level` (enum `ProductLevel` : débutant, intermédiaire, confirmé) et un `Product::slug` unique.
- `OrderItem` est un snapshot immuable (`readOnly`, constructeur privé, `snapshot()`), avec `ON DELETE SET NULL` sur le produit.
- Le statut de `Order` passe par `enumType: OrderStatus`, avec `getMarking()` et `setMarking()` réservés au workflow. Il n'y a aucun `setStatus()`.
- Le stock n'est modifié que par `increaseStock()` et `decrementStock()` (exception si le stock est insuffisant).
- La migration crée aussi `messenger_messages` (transport Doctrine de Messenger, conservé pour les futurs envois asynchrones).

## Raison

L'étape 4 de `PLAN.md` conditionne les étapes 5 à 11 : fixtures, catalogue, panier, workflow et admin.

## Vérification

`verificateur` : **OK**
- lint:container, lint:twig et lint:yaml OK ;
- `doctrine:schema:validate` OK ;
- `php -l` OK sur les 16 fichiers ;
- `strict_types` présent partout ;
- aucun `float` et aucun `setStatus` ;
- PHPUnit tourne, mais aucun test n'existe encore.

## Mémoire

`.claude/MEMORY.md` mis à jour :
- « Point de reprise » réécrit pour l'étape 4 ;
- « Décisions » : modèle de données, plus `level` et `slug` ;
- « Points ouverts » : questions reportées de l'ADR 0001.

## Message de commit proposé

```
feat: modèle de données (User, Category, Product, Order, OrderItem) et migration initiale (étape 4)

- enums OrderStatus et ProductLevel, TimestampableTrait, InsufficientStockException
- ADR 0001 et docs/architecture/database-schema.md
- migration Version20261210102222 (UUIDv7 BINARY(16), montants INT UNSIGNED)
```
