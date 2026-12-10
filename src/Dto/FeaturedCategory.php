<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Category;

/**
 * Catégorie mise en avant sur l'accueil : le nombre de produits actifs et une image représentative.
 */
final readonly class FeaturedCategory
{
    public function __construct(
        public Category $category,
        public int $productCount,
        public ?string $imageFilename,
    ) {
    }
}
