# Schéma de la base de données

Boutique factice d'instruments de **percussions** (public : passionnés de musique et débutants).
SGBD : MariaDB 11.4 (`serverVersion=11.4.0-MariaDB`, `utf8mb4`), Doctrine ORM 3.x, DBAL 4.

Décisions de référence : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md), [ADR 0002 — Commande et workflow `order_process`](decisions/0002-commande-et-workflow.md).

---

## 1. Règles transverses (non négociables)

| Règle | Application |
|---|---|
| Identifiants | **UUIDv7** (`Symfony\Component\Uid\UuidV7`) pour **toutes** les entités métier : `User`, `Category`, `Product`, `Order`, `OrderItem` (seule dérogation : la table technique `order_reference_counter`, clé = année, ADR 0002). Type Doctrine `uuid` (`UuidType::NAME`), généré dans le constructeur (`new UuidV7()`), donc connu avant le `persist()`. Sur MariaDB, DBAL 4 n'a pas de type GUID natif : la colonne est un **`BINARY(16)`**. |
| Montants | **Centimes en `int`** (`1999` = 19,99 €). `float` et `decimal` interdits. Colonnes `INT UNSIGNED`. Monnaie unique : euro (pas de colonne devise). |
| Images | Seul le nom de fichier est stocké : `imageFilename` `VARCHAR(255)` nullable. Jamais de BLOB. Fichiers dans `public/uploads/products/` (mapping Vich `products`). |
| Snapshot | `OrderItem` copie `productName`, `productImage`, `unitPriceInCents` au moment de l'achat. Aucun setter, entité `readOnly`. Le lien vers `Product` est facultatif (`ON DELETE SET NULL`). |
| Statut de commande | Enum `App\Enum\OrderStatus` (BackedEnum `string`). Colonne `VARCHAR(20)` mappée avec `enumType`. Pas de `setStatus()` : seul le workflow `order_process` change l'état. |
| Dates | `datetime_immutable` (`\DateTimeImmutable`). `createdAt` posé dans le constructeur, `updatedAt` mis à jour en `PreUpdate`. |
| Nommage | Stratégie `underscore` : propriété `priceInCents` → colonne `price_in_cents`. Table de `Order` : **`orders`** (`order` est un mot réservé SQL). |

### Requêtes sur des UUID

Comme les UUID sont stockés en binaire, tout paramètre DQL / QueryBuilder portant sur un UUID doit être typé :
`->setParameter('id', $uuid, UuidType::NAME)` ; pour une liste (`IN`), passer `array_map(fn (Uuid $u) => $u->toBinary(), $uuids)` avec `ArrayParameterType::BINARY`. Les méthodes `find()` / `findBy(['id' => $uuid])` gèrent la conversion seules. À retenir pour le `CartService` (étape 8).

---

## 2. Enum `App\Enum\OrderStatus`

BackedEnum `string` :

| Cas | Valeur | Sens |
|---|---|---|
| `Cart` | `cart` | Commande créée depuis le panier, pas encore soumise (place initiale du workflow) |
| `PendingPayment` | `pending_payment` | En attente du paiement |
| `Paid` | `paid` | Payée (stock décrémenté, email envoyé) |
| `Shipped` | `shipped` | Expédiée |
| `Cancelled` | `cancelled` | Annulée (abandon de paiement, annulation) |
| `Refunded` | `refunded` | Remboursée |

Méthode `label(): string` (libellé français pour Twig et EasyAdmin).

### Workflow `order_process` (ADR 0002)

`state_machine`, `marking_store: { type: method, property: marking }`, `initial_marking: cart`, configuré dans `config/packages/workflow.yaml`.

| Transition | De | Vers |
|---|---|---|
| `checkout` | `cart` | `pending_payment` |
| `pay` | `pending_payment` | `paid` |
| `ship` | `paid` | `shipped` |
| `cancel` | `cart`, `pending_payment` | `cancelled` |
| `refund` | `paid`, `shipped` | `refunded` |

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    pending_payment --> paid : pay
    paid --> shipped : ship
    cart --> cancelled : cancel
    pending_payment --> cancelled : cancel
    paid --> refunded : refund
    shipped --> refunded : refund
    cancelled --> [*]
    refunded --> [*]
```

Gardes (`workflow.order_process.guard.*`) : `checkout` exige au moins une ligne, un total > 0 et une référence ; `pay` (étape 10) exige un stock suffisant pour chaque ligne, vérifié sous verrou pessimiste.

---

## 3. Entités

### 3.1 `User` — table `user`

| Champ | Type Doctrine | SQL | Contraintes |
|---|---|---|---|
| `id` | `uuid` | `BINARY(16)` PK | UUIDv7 |
| `email` | `string(180)` | `VARCHAR(180)` | **unique**, non nul, normalisé en minuscules |
| `roles` | `json` | `JSON` (LONGTEXT sur MariaDB) | tableau de chaînes ; `ROLE_USER` ajouté à la lecture, jamais stocké |
| `password` | `string(255)` | `VARCHAR(255)` | hash uniquement (jamais de mot de passe en clair en base) |
| `firstName` | `string(100)` | `VARCHAR(100)` | non nul |
| `lastName` | `string(100)` | `VARCHAR(100)` | non nul |
| `createdAt` | `datetime_immutable` | `DATETIME` | non nul |
| `updatedAt` | `datetime_immutable` | `DATETIME` | non nul |

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface` ; identifiant de connexion = `email`.

### 3.2 `Category` — table `category`

Type d'instrument (un seul niveau, pas d'arborescence).

| Champ | Type Doctrine | SQL | Contraintes |
|---|---|---|---|
| `id` | `uuid` | `BINARY(16)` PK | UUIDv7 |
| `name` | `string(100)` | `VARCHAR(100)` | **unique**, non nul |
| `slug` | `string(120)` | `VARCHAR(120)` | **unique**, non nul, `[a-z0-9-]+` |
| `description` | `text` | `LONGTEXT` | nullable |
| `createdAt` / `updatedAt` | `datetime_immutable` | `DATETIME` | non nuls |

Exemples de catégories (données de démo, étape 5 — non figées dans le schéma) : Batteries acoustiques, Batteries électroniques, Caisses claires, Cymbales, Percussions à main (djembés, cajóns, congas, bongos), Percussions mélodiques (xylophones, glockenspiels, handpans), Accessoires (baguettes, peaux, housses).

### 3.3 `Product` — table `product`

| Champ | Type Doctrine | SQL | Contraintes |
|---|---|---|---|
| `id` | `uuid` | `BINARY(16)` PK | UUIDv7, utilisé dans l'URL publique |
| `category` | ManyToOne `Category` | `category_id BINARY(16)` FK | non nul, `ON DELETE RESTRICT` |
| `name` | `string(150)` | `VARCHAR(150)` | non nul |
| `slug` | `string(170)` | `VARCHAR(170)` | **unique**, non nul, `[a-z0-9-]+` ; lisibilité / SEO, l'URL reste fondée sur l'UUID (ajout du 2026-12-10) |
| `level` | `enumType: ProductLevel` | `VARCHAR(20)` | non nul, défaut `beginner` (`beginner`, `intermediate`, `advanced`) ; filtre pour le public débutant (ajout du 2026-12-10) |
| `brand` | `string(100)` | `VARCHAR(100)` | nullable (Pearl, Zildjian, Meinl…) |
| `description` | `text` | `LONGTEXT` | non nul |
| `priceInCents` | `integer` unsigned | `INT UNSIGNED` | > 0 |
| `stock` | `integer` unsigned | `INT UNSIGNED` | ≥ 0, défaut 0 |
| `imageFilename` | `string(255)` | `VARCHAR(255)` | nullable |
| `imageFile` | — (non mappé) | — | `File` Vich, mapping `products` |
| `isActive` | `boolean` | `TINYINT(1)` | défaut `true` ; produit masqué du catalogue si `false` |
| `createdAt` / `updatedAt` | `datetime_immutable` | `DATETIME` | non nuls |

Index : index de clé étrangère automatique sur `category_id` (nom généré par Doctrine, `IDX_…`), `idx_product_active_created` (`is_active`, `created_at`) pour la liste du catalogue, `idx_product_level` (`level`), index unique sur `slug`.

### 3.4 `Order` — table `orders`

| Champ | Type Doctrine | SQL | Contraintes |
|---|---|---|---|
| `id` | `uuid` | `BINARY(16)` PK | UUIDv7 |
| `customer` | ManyToOne `User` | `customer_id BINARY(16)` FK | non nul, `ON DELETE RESTRICT` |
| `status` | `string(20)` + `enumType: OrderStatus` | `VARCHAR(20)` | non nul, défaut `cart` |
| `reference` | `string(20)` | `VARCHAR(20)` | nullable, **unique** ; `RHY-AAAA-NNNNNN`, attribuée au checkout (ADR 0002), immuable ensuite |
| `totalInCents` | `integer` unsigned | `INT UNSIGNED` | somme des lignes, calculée à la création |
| `paymentReference` | `string(255)` | `VARCHAR(255)` | nullable (identifiant de la passerelle, utile pour Stripe) |
| `paidAt` | `datetime_immutable` | `DATETIME` | nullable |
| `createdAt` / `updatedAt` | `datetime_immutable` | `DATETIME` | non nuls |
| `items` | OneToMany `OrderItem` | — | `cascade: ['persist']` |

Index : index de clé étrangère sur `customer_id`, `idx_order_status` (`status`), `idx_order_created_at` (`created_at`), `idx_order_payment_reference` (`payment_reference`), unique `uniq_order_reference` (`reference`).

### 3.5 `OrderItem` — table `order_item` (snapshot immuable)

| Champ | Type Doctrine | SQL | Contraintes |
|---|---|---|---|
| `id` | `uuid` | `BINARY(16)` PK | UUIDv7 |
| `order` | ManyToOne `Order` | `order_id BINARY(16)` FK | non nul, `ON DELETE CASCADE` |
| `product` | ManyToOne `Product` | `product_id BINARY(16)` FK | **nullable**, `ON DELETE SET NULL` |
| `productName` | `string(150)` | `VARCHAR(150)` | copie de `Product::name` |
| `productImage` | `string(255)` | `VARCHAR(255)` | nullable, copie de `Product::imageFilename` |
| `unitPriceInCents` | `integer` unsigned | `INT UNSIGNED` | copie de `Product::priceInCents` |
| `quantity` | `integer` unsigned | `INT UNSIGNED` | ≥ 1 |

Contrainte unique : `uniq_order_item_order_product` (`order_id`, `product_id`) — un produit n'apparaît qu'une fois par commande. Le total de ligne (`unitPriceInCents × quantity`) est calculé, pas stocké.

### 3.6 `OrderReferenceCounter` — table `order_reference_counter` (technique)

Compteur annuel des références de commande. Écrit uniquement en SQL (DBAL) par `App\Service\OrderReferenceGenerator`, dans la transaction du checkout ; mappé en entité seulement pour que les migrations le connaissent.

| Champ | Type Doctrine | SQL | Contraintes |
|---|---|---|---|
| `year` | `smallint` unsigned | `SMALLINT UNSIGNED` PK | année de la commande |
| `lastValue` | `integer` unsigned | `INT UNSIGNED` | dernier numéro attribué |

Incrément atomique : `INSERT … ON DUPLICATE KEY UPDATE last_value = last_value + 1` puis lecture de `last_value` ; la ligne reste verrouillée jusqu'au commit (pas de course, pas de trou en cas de rollback).

---

## 4. Relations

| Relation | Cardinalité | Côté propriétaire | Suppression |
|---|---|---|---|
| `Category` → `Product` | 1 — N | `Product.category` | `RESTRICT` : une catégorie non vide ne se supprime pas |
| `User` → `Order` | 1 — N | `Order.customer` | `RESTRICT` : on ne supprime pas un client ayant des commandes |
| `Order` → `OrderItem` | 1 — N | `OrderItem.order` | `CASCADE` |
| `Product` → `OrderItem` | 1 — N (facultatif) | `OrderItem.product` | `SET NULL` : la ligne garde son snapshot |

Pas de relation inverse `Product::orderItems` ni `User::orders` obligatoire (requêtes par repository) ; `Order::items` est la seule collection inverse indispensable.

---

## 5. Diagramme

```mermaid
erDiagram
    USER ||--o{ ORDERS : "passe"
    CATEGORY ||--o{ PRODUCT : "regroupe"
    ORDERS ||--|{ ORDER_ITEM : "contient"
    PRODUCT |o--o{ ORDER_ITEM : "source du snapshot"

    USER {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password "hash"
        varchar100 first_name
        varchar100 last_name
        datetime created_at
        datetime updated_at
    }
    CATEGORY {
        binary16 id PK "UUIDv7"
        varchar100 name UK
        varchar120 slug UK
        longtext description "nullable"
        datetime created_at
        datetime updated_at
    }
    PRODUCT {
        binary16 id PK "UUIDv7"
        binary16 category_id FK
        varchar150 name
        varchar170 slug UK
        varchar20 level "ProductLevel"
        varchar100 brand "nullable"
        longtext description
        int price_in_cents "centimes, unsigned"
        int stock "unsigned"
        varchar255 image_filename "nullable"
        tinyint is_active
        datetime created_at
        datetime updated_at
    }
    ORDERS {
        binary16 id PK "UUIDv7"
        binary16 customer_id FK
        varchar20 status "OrderStatus"
        varchar20 reference UK "nullable, RHY-AAAA-NNNNNN"
        int total_in_cents "centimes, unsigned"
        varchar255 payment_reference "nullable"
        datetime paid_at "nullable"
        datetime created_at
        datetime updated_at
    }
    ORDER_ITEM {
        binary16 id PK "UUIDv7"
        binary16 order_id FK
        binary16 product_id FK "nullable, SET NULL"
        varchar150 product_name "snapshot"
        varchar255 product_image "snapshot, nullable"
        int unit_price_in_cents "snapshot, centimes"
        int quantity "unsigned"
    }
```

---

## 6. Invariants métier portés par les entités

- `Product::decrementStock(int $quantity)` lève `App\Exception\InsufficientStockException` si le stock est insuffisant ; le stock ne devient jamais négatif. Appelée uniquement par l'`EventSubscriber` de `workflow.order_process.completed.pay` (étape 10).
- `Order::assignReference(string $reference)` n'est autorisée qu'une fois, à l'état `cart`, au format `RHY-AAAA-NNNNNN`.
- `Order::addItem(Product $product, int $quantity)` n'est autorisée qu'à l'état `cart` ; elle crée le snapshot `OrderItem` et recalcule `totalInCents`. Une fois la commande sortie de `cart`, ses lignes et son total sont figés.
- Le statut d'une `Order` ne change que par le workflow `order_process` (marking store sur `getMarking()` / `setMarking()`, réservés au composant Workflow).
- `OrderItem` n'a aucun setter et est déclaré `readOnly` : Doctrine ignore toute modification après insertion.

Table technique hors entités métier : `messenger_messages` (transport Doctrine de Messenger, créée par les migrations ; les emails actuels partent en `sync`, donc elle n'est pas alimentée par le flux courant).

## 7. Points non tranchés (à reprendre aux étapes indiquées)

- Adresse de livraison / facturation : **reportée** (absente de la maquette et du cahier des charges) ; si retenue, `#[ORM\Embedded]` snapshot sur `Order` (ADR 0002 §5).
- Référence lisible : **tranchée** (ADR 0002 §4).
- Concurrence sur le stock : **tranchée** — aucun verrou au checkout, verrou pessimiste `PESSIMISTIC_WRITE` sur les produits dans la transaction de paiement (étape 10, ADR 0002 §3).
- Vérification de l'email à l'inscription (`isVerified`) et anonymisation RGPD des comptes : étape 7 / plus tard.
- Traduction des noms et descriptions (anglais, néerlandais, arabe à confirmer) : hors schéma actuel, à concevoir avant l'étape de traduction.
