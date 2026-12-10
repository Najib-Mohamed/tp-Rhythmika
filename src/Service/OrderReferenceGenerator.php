<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Génère les références de commande « RHY-AAAA-NNNNNN » (compteur annuel, sans trou).
 * À appeler dans la transaction qui crée la commande : la ligne du compteur reste verrouillée jusqu'au commit.
 */
final class OrderReferenceGenerator
{
    public const PREFIX = 'RHY';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    public function next(): string
    {
        if (!$this->connection->isTransactionActive()) {
            throw new \LogicException('La génération d\'une référence doit avoir lieu dans une transaction.');
        }

        $year = (int) $this->clock->now()->format('Y');

        $this->connection->executeStatement(
            'INSERT INTO order_reference_counter (year, last_value) VALUES (:year, 1) ON DUPLICATE KEY UPDATE last_value = last_value + 1',
            ['year' => $year],
        );
        $value = (int) $this->connection->fetchOne(
            'SELECT last_value FROM order_reference_counter WHERE year = :year',
            ['year' => $year],
        );

        return \sprintf('%s-%04d-%06d', self::PREFIX, $year, $value);
    }
}
