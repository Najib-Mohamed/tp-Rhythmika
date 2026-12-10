<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\FeaturedCategory;
use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * @return list<Category> catégories triées par nom
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('c')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Catégories ayant au moins un produit actif, triées par nombre de produits actifs décroissant.
     * L'image est celle d'un produit actif de la catégorie (MAX : choix déterministe).
     *
     * @return list<FeaturedCategory>
     */
    public function findFeatured(int $limit): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('c AS category', 'COUNT(p.id) AS productCount', 'MAX(p.imageFilename) AS imageFilename')
            ->innerJoin(Product::class, 'p', 'WITH', 'p.category = c AND p.isActive = :active')
            ->setParameter('active', true)
            ->groupBy('c.id')
            ->orderBy('productCount', 'DESC')
            ->addOrderBy('c.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $row): FeaturedCategory => new FeaturedCategory($row['category'], (int) $row['productCount'], $row['imageFilename']),
            $rows,
        );
    }
}
