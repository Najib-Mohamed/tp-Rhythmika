<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CatalogFilter;
use App\Entity\Category;
use App\Entity\Product;
use App\Enum\ProductLevel;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Façade de lecture du catalogue public : seuls les produits actifs sont exposés.
 */
final readonly class CatalogService
{
    public const PER_PAGE = 12;

    public function __construct(
        private ProductRepository $productRepository,
        private CategoryRepository $categoryRepository,
    ) {
    }

    /**
     * @return list<Category>
     */
    public function getCategories(): array
    {
        return $this->categoryRepository->findAllOrdered();
    }

    public function findCategoryBySlug(string $slug): ?Category
    {
        return $this->categoryRepository->findOneBy(['slug' => $slug]);
    }

    /**
     * @return Paginator<Product>
     */
    public function search(CatalogFilter $filter): Paginator
    {
        return $this->productRepository->findActivePaginated($filter->categorie, $filter->niveau, $filter->page, self::PER_PAGE);
    }

    /**
     * Nombre de pages pour un résultat paginé (au moins 1).
     *
     * @param Paginator<Product> $paginator
     */
    public function countPages(Paginator $paginator): int
    {
        return max(1, (int) ceil($paginator->count() / self::PER_PAGE));
    }

    /**
     * @return list<Product>
     */
    public function getLatestAvailable(int $limit = 8): array
    {
        return $this->productRepository->findLatestAvailable($limit);
    }

    /**
     * @return list<Product>
     */
    public function getBeginnerSelection(int $limit = 4): array
    {
        return $this->productRepository->findAvailableByLevel(ProductLevel::Beginner, $limit);
    }
}
