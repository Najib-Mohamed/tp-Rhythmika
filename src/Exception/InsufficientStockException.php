<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsque le stock disponible ne couvre pas la quantité demandée.
 */
class InsufficientStockException extends \DomainException
{
}
