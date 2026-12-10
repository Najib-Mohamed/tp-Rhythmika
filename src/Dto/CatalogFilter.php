<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ProductLevel;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filtres du catalogue lus dans la query string (?categorie=…&niveau=…&prixMax=…&page=…).
 */
final readonly class CatalogFilter
{
    /** Slug de catégorie ; une valeur vide (radio « Toutes les percussions ») équivaut à l'absence de filtre. */
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Slug de catégorie invalide.')]
    #[Assert\Length(max: 120)]
    public ?string $categorie;

    public function __construct(
        ?string $categorie = null,
        public ?ProductLevel $niveau = null,
        /** Budget maximum en euros entiers (ex. 200 pour 200,00 €). */
        #[Assert\Positive(message: 'Le budget maximum doit être un entier positif.')]
        #[Assert\LessThanOrEqual(value: 1_000_000, message: 'Le budget maximum est trop élevé.')]
        public ?int $prixMax = null,
        #[Assert\Positive(message: 'La page doit être un entier positif.')]
        #[Assert\LessThanOrEqual(value: 100000)]
        public int $page = 1,
    ) {
        $this->categorie = '' === $categorie ? null : $categorie;
    }

    /**
     * Budget maximum converti en centimes (int, jamais de float), ou null si absent.
     */
    public function prixMaxEnCentimes(): ?int
    {
        return null === $this->prixMax ? null : $this->prixMax * 100;
    }
}
