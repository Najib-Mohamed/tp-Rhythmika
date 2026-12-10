<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Product;
use App\Enum\ProductLevel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs, filtrables par catégorie, niveau et budget maximum (en centimes), paginés (plus récents d'abord).
     *
     * @return Paginator<Product>
     */
    public function findActivePaginated(?string $categorySlug, ?ProductLevel $level, int $page, int $perPage, ?int $maxPriceInCents = null): Paginator
    {
        $qb = $this->createActiveQueryBuilder()
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $categorySlug) {
            $qb->andWhere('c.slug = :categorySlug')->setParameter('categorySlug', $categorySlug);
        }
        if (null !== $level) {
            $qb->andWhere('p.level = :level')->setParameter('level', $level);
        }

        if (null !== $maxPriceInCents) {
            $qb->andWhere('p.priceInCents <= :maxPrice')->setParameter('maxPrice', $maxPriceInCents);
        }

        return new Paginator($qb, fetchJoinCollection: false);
    }

    /**
     * Produits actifs et en stock les plus récents.
     *
     * @return list<Product>
     */
    public function findLatestAvailable(int $limit): array
    {
        return $this->findAvailable(null, $limit);
    }

    /**
     * Produits actifs et en stock d'un niveau donné, les plus récents d'abord.
     *
     * @return list<Product>
     */
    public function findAvailableByLevel(ProductLevel $level, int $limit): array
    {
        return $this->findAvailable($level, $limit);
    }

    /**
     * Produits actifs correspondant aux UUID donnés (RFC 4122), en une seule requête.
     * Les identifiants inconnus ou inactifs sont simplement absents du résultat.
     *
     * @param list<string> $uuids
     *
     * @return list<Product>
     */
    public function findActiveByUuids(array $uuids): array
    {
        if ([] === $uuids) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->where('p.isActive = :active')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('active', true)
            ->setParameter('ids', array_map(static fn (string $uuid): string => Uuid::fromString($uuid)->toBinary(), $uuids), ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();
    }

    /**
     * Verrouille (PESSIMISTIC_WRITE) et rafraîchit les produits donnés, triés par id pour éviter les interblocages.
     * À appeler dans une transaction.
     *
     * @param list<Uuid> $ids
     *
     * @return list<Product>
     */
    public function lockByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /**
     * @return list<Product>
     */
    private function findAvailable(?ProductLevel $level, int $limit): array
    {
        $qb = $this->createActiveQueryBuilder()
            ->andWhere('p.stock > 0')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limit);

        if (null !== $level) {
            $qb->andWhere('p.level = :level')->setParameter('level', $level);
        }

        return $qb->getQuery()->getResult();
    }

    private function createActiveQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->where('p.isActive = :active')
            ->setParameter('active', true);
    }
}
