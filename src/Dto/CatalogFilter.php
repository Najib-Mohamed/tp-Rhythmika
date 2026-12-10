<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ProductLevel;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filtres du catalogue lus dans la query string (?categorie=…&niveau=…&page=…).
 */
final readonly class CatalogFilter
{
    public function __construct(
        #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Slug de catégorie invalide.')]
        #[Assert\Length(max: 120)]
        public ?string $categorie = null,
        public ?ProductLevel $niveau = null,
        #[Assert\Positive(message: 'La page doit être un entier positif.')]
        #[Assert\LessThanOrEqual(value: 100000)]
        public int $page = 1,
    ) {
    }
}
