<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compteur annuel des références de commande (RHY-AAAA-NNNNNN).
 *
 * Entité technique, mappée uniquement pour que les migrations connaissent la table ; elle est écrite
 * en SQL par OrderReferenceGenerator (upsert atomique). Dérogation assumée à l'UUIDv7 (ADR 0002 §4) :
 * la clé est l'année et la table n'est jamais exposée.
 */
#[ORM\Entity]
#[ORM\Table(name: 'order_reference_counter')]
class OrderReferenceCounter
{
    #[ORM\Id]
    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    private int $year;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    private int $lastValue;

    public function __construct(int $year, int $lastValue = 0)
    {
        $this->year = $year;
        $this->lastValue = $lastValue;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getLastValue(): int
    {
        return $this->lastValue;
    }
}
