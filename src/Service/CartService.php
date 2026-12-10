<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CartLine;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Panier stocké en session sous forme de paires [productUuid (RFC 4122) => quantité].
 *
 * Aucun prix n'est jamais stocké en session : il est relu en base à chaque calcul.
 * Le service est sans état propre (tout vit en session) : il peut être injecté tel quel.
 */
final class CartService
{
    public const SESSION_KEY = 'cart';
    public const MAX_QUANTITY = 99;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * Ajoute une quantité d'un produit (cumulée à l'existant), plafonnée au stock et à MAX_QUANTITY.
     * Un produit inactif ou en rupture est refusé.
     *
     * @return int quantité réellement ajoutée (0 si refus ou plafond déjà atteint)
     */
    public function add(Product $product, int $quantity = 1): int
    {
        if ($quantity < 1 || !$product->isActive() || !$product->isAvailable()) {
            return 0;
        }

        $key = $product->getId()->toRfc4122();
        $quantities = $this->getQuantities();
        $current = $quantities[$key] ?? 0;
        $new = min($current + $quantity, $this->maxFor($product));

        $quantities[$key] = $new;
        $this->save($quantities);

        return max(0, $new - $current);
    }

    /**
     * Fixe la quantité d'un produit. Une quantité < 1, un produit inconnu, inactif ou en rupture retire la ligne.
     *
     * @return int quantité effectivement enregistrée (0 si la ligne a été retirée)
     */
    public function setQuantity(Uuid|string $productId, int $quantity): int
    {
        $key = $this->normalize($productId);
        if (null === $key) {
            return 0;
        }

        if ($quantity < 1) {
            $this->remove($key);

            return 0;
        }

        $product = $this->products->findActiveByUuids([$key])[0] ?? null;
        if (null === $product || !$product->isAvailable()) {
            $this->remove($key);

            return 0;
        }

        $quantities = $this->getQuantities();
        $quantities[$key] = min($quantity, $this->maxFor($product));
        $this->save($quantities);

        return $quantities[$key];
    }

    public function remove(Uuid|string $productId): void
    {
        $key = $this->normalize($productId);
        if (null === $key) {
            return;
        }

        $quantities = $this->getQuantities();
        unset($quantities[$key]);
        $this->save($quantities);
    }

    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    /**
     * Contenu brut du panier [uuid => quantité], nettoyé des entrées invalides (UUID mal formé, quantité < 1).
     *
     * @return array<string, int>
     */
    public function getQuantities(): array
    {
        $session = $this->requestStack->getSession();
        $raw = $session->get(self::SESSION_KEY, []);
        $clean = [];

        if (\is_array($raw)) {
            foreach ($raw as $key => $quantity) {
                $uuid = $this->normalize((string) $key);
                if (null === $uuid || !\is_int($quantity) || $quantity < 1) {
                    continue;
                }
                $clean[$uuid] = min($quantity, self::MAX_QUANTITY);
            }
        }

        if ($clean !== $raw) {
            $this->save($clean);
        }

        return $clean;
    }

    /**
     * Nombre total d'articles (somme des quantités des lignes valides).
     * Panier vide : aucune requête SQL ; sinon une requête qui purge aussi les produits devenus indisponibles.
     */
    public function count(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->quantity, $this->getLines()));
    }

    /**
     * Lignes du panier, chargées en une seule requête. Les produits inconnus, inactifs ou en rupture
     * sont retirés de la session, et les quantités excédant le stock sont ramenées au stock disponible.
     *
     * @return list<CartLine>
     */
    public function getLines(): array
    {
        $quantities = $this->getQuantities();
        if ([] === $quantities) {
            return [];
        }

        $byUuid = [];
        foreach ($this->products->findActiveByUuids(array_keys($quantities)) as $product) {
            $byUuid[$product->getId()->toRfc4122()] = $product;
        }

        $lines = [];
        $kept = [];
        foreach ($quantities as $key => $quantity) {
            $product = $byUuid[$key] ?? null;
            if (null === $product || !$product->isAvailable()) {
                continue;
            }
            $quantity = min($quantity, $this->maxFor($product));
            $kept[$key] = $quantity;
            $lines[] = new CartLine($product, $quantity);
        }

        if ($kept !== $quantities) {
            $this->save($kept);
        }

        return $lines;
    }

    /**
     * Sous-total du panier en centimes (prix lus en base).
     */
    public function getSubtotalInCents(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->totalInCents, $this->getLines()));
    }

    /**
     * Quantité maximale commandable pour un produit : stock disponible plafonné à MAX_QUANTITY.
     */
    public function maxFor(Product $product): int
    {
        return min($product->getStock(), self::MAX_QUANTITY);
    }

    private function normalize(Uuid|string $id): ?string
    {
        if ($id instanceof Uuid) {
            return $id->toRfc4122();
        }

        return Uuid::isValid($id) ? Uuid::fromString($id)->toRfc4122() : null;
    }

    /**
     * @param array<string, int> $quantities
     */
    private function save(array $quantities): void
    {
        $session = $this->requestStack->getSession();
        if ([] === $quantities) {
            $session->remove(self::SESSION_KEY);

            return;
        }
        $session->set(self::SESSION_KEY, $quantities);
    }
}
