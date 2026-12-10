<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes en attente de paiement d'un client, de la plus récente à la plus ancienne.
     *
     * @return list<Order>
     */
    public function findPendingPaymentFor(User $customer): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')
            ->andWhere('o.status = :status')
            ->setParameter('customer', $customer->getId(), 'uuid')
            ->setParameter('status', OrderStatus::PendingPayment)
            ->orderBy('o.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Comme findPendingPaymentFor(), mais relit les lignes avec un verrou d'écriture et les rafraîchit :
     * à appeler dans une transaction. Une commande payée entre-temps n'est plus renvoyée.
     *
     * @return list<Order>
     */
    public function findPendingPaymentForUpdate(User $customer): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')
            ->andWhere('o.status = :status')
            ->setParameter('customer', $customer->getId(), 'uuid')
            ->setParameter('status', OrderStatus::PendingPayment)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /**
     * Commandes d'un client hors panier, de la plus récente à la plus ancienne.
     *
     * @return list<Order>
     */
    public function findPlacedFor(User $customer): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')
            ->andWhere('o.status != :cart')
            ->setParameter('customer', $customer->getId(), 'uuid')
            ->setParameter('cart', OrderStatus::Cart)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
