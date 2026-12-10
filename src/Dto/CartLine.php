<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Product;

/**
 * Ligne du panier : produit chargé depuis la base, quantité et total de ligne (en centimes).
 */
final readonly class CartLine
{
    public int $unitPriceInCents;
    public int $totalInCents;

    public function __construct(
        public Product $product,
        public int $quantity,
    ) {
        $this->unitPriceInCents = $product->getPriceInCents();
        $this->totalInCents = $this->unitPriceInCents * $quantity;
    }
}
