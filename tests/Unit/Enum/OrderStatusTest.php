<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    public function testLEnumContientExactementSixStatuts(): void
    {
        self::assertCount(6, OrderStatus::cases(), 'OrderStatus doit exposer 6 valeurs.');
        self::assertSame(
            ['cart', 'pending_payment', 'paid', 'shipped', 'cancelled', 'refunded'],
            array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()),
        );
    }

    public function testChaqueStatutADUnLibelleNonVide(): void
    {
        foreach (OrderStatus::cases() as $statut) {
            self::assertNotSame('', $statut->label(), \sprintf('Le statut %s doit avoir un libellé.', $statut->value));
        }
    }
}
