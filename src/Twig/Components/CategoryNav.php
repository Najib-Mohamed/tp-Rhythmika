<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Category;
use App\Service\CatalogService;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Liste des catégories de l'en-tête : <twig:CategoryNav />.
 */
#[AsTwigComponent]
final class CategoryNav
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    /**
     * @return list<Category>
     */
    public function getCategories(): array
    {
        return $this->catalog->getCategories();
    }
}
