# ADR 0001 — Modèle de données

- **Date :** 2026-12-10
- **Statut :** accepté
- **Étape :** 4 de `PLAN.md`
- **Détail du schéma :** [`docs/architecture/database-schema.md`](../database-schema.md)

## Contexte

Le cahier des charges impose les entités `User`, `Product`, `Order`, `OrderItem`, des UUIDv7 pour `Product`, `Order` et `User`, des montants en centimes `int`, un `imageFilename` en `VARCHAR(255)`, un snapshot `OrderItem` et un statut porté par la BackedEnum `App\Enum\OrderStatus`. Il laisse au stagiaire le choix d'une entité de catégorie / type d'instrument.

La boutique vend des **percussions** à des **passionnés et des débutants**. Cette famille se découpe naturellement en types très différents (batteries acoustiques et électroniques, caisses claires, cymbales, percussions à main, percussions mélodiques, accessoires). Un débutant cherche d'abord par type d'instrument.

Les étapes suivantes imposent aussi des contraintes : panier en session indexé par UUID (étape 8), workflow `order_process` en `state_machine` (étape 9), stockage d'une référence de paiement pour Stripe (plus tard), back-office EasyAdmin avec upload Vich (étape 11), authentification par email (étape 7).

## Décision

1. **Entité `Category`** (type d'instrument), relation `ManyToOne` obligatoire depuis `Product`, **un seul niveau**, avec `name` et `slug` uniques. Suppression `RESTRICT`.
2. **UUIDv7 pour toutes les entités**, y compris `Category` et `OrderItem`, générés dans le constructeur (`new UuidV7()`), type Doctrine `uuid` (stocké en `BINARY(16)` sur MariaDB).
3. **Montants** en `INT UNSIGNED` (centimes) : `Product.priceInCents`, `Order.totalInCents`, `OrderItem.unitPriceInCents`. Euro unique, pas de colonne devise.
4. **`OrderItem` immuable** : constructeur nommé `OrderItem::snapshot(Order, Product, int)`, aucun setter, `#[ORM\Entity(readOnly: true)]`. Lien `product` nullable en `ON DELETE SET NULL` : supprimer un produit n'altère pas l'historique.
5. **`Order` mappée sur la table `orders`** ; `customer` obligatoire (`ON DELETE RESTRICT`) : pas de commande invité. `totalInCents` stocké (figé à la création) plutôt que recalculé. Champs `paymentReference` et `paidAt` nullables anticipés pour l'étape 10.
6. **Statut** : colonne `status` mappée avec `enumType: OrderStatus`. Le marking store du workflow utilisera la propriété virtuelle `marking` (méthodes `getMarking(): OrderStatus` / `setMarking(OrderStatus, array $context = [])`, réservées au Workflow). Le `MethodMarkingStore` de Symfony 7.4 convertit nativement les BackedEnum. **Aucune méthode `setStatus()`.**
7. **Dates** en `datetime_immutable` via un trait `App\Entity\Trait\TimestampableTrait` (`createdAt` dans le constructeur, `updatedAt` en `PreUpdate`), sans dépendance supplémentaire (pas de Gedmo).
8. **`Product.isActive`** pour retirer un produit du catalogue sans le supprimer ; `brand` nullable.

## Alternatives écartées

- **Pas de catégorie** : catalogue plat, impossible de filtrer par type ; mauvais pour le public débutant.
- **Catégories arborescentes** (parent/enfant, Gedmo Tree) : complexité inutile pour une dizaine de types ; un second niveau pourra être ajouté par une migration.
- **Tags `ManyToMany`** : flexible mais flou pour la navigation ; pas demandé.
- **Identifiants entiers auto-incrémentés** pour `Category` et `OrderItem` : conventions mixtes et identifiants séquentiels exposables (EasyAdmin, URL).
- **`float` / `decimal`** pour les montants : interdit par le cahier des charges (erreurs d'arrondi / conversion en chaîne).
- **Total de commande recalculé à la volée** : dépendrait des lignes à chaque lecture ; stocké, il fait foi pour le paiement.
- **Propriétés PHP `readonly` sur `OrderItem`** : possibles, mais l'absence de setter + `readOnly: true` suffit et évite tout conflit avec l'hydratation et les objets paresseux de Doctrine.
- **Marking store sur la propriété `status`** : imposerait une méthode publique `setStatus()`, contraire à la règle §4.3 de `CLAUDE.md`.

## Conséquences

- Les requêtes DQL portant sur des UUID doivent typer les paramètres (`UuidType::NAME`, ou `toBinary()` pour un `IN`) — à appliquer dans le `CartService`.
- Une catégorie ne peut pas être supprimée tant qu'elle contient des produits ; un client ne peut pas être supprimé s'il a des commandes (anonymisation à prévoir plus tard).
- Les fixtures (étape 5) doivent créer les catégories avant les produits.
- Le workflow (étape 9) se configure avec `marking_store: { type: method, property: marking }`.
- Restent ouverts : adresse de livraison, référence lisible de commande, verrouillage du stock, vérification d'email, traduction du contenu.
- Complément du 2026-12-10 (validé par l'utilisateur) : `Product` reçoit un champ `level` (enum `App\Enum\ProductLevel` : débutant, intermédiaire, confirmé) et un `slug` unique ; l'UUID reste l'identifiant des URL.
