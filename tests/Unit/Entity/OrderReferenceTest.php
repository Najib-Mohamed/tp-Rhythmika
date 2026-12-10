<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use PHPUnit\Framework\TestCase;

final class OrderReferenceTest extends TestCase
{
    public function testLaReferenceEstAttribueUneSeuleFois(): void
    {
        $order = new Order(Fabrique::utilisateur());
        self::assertNull($order->getReference());

        $order->assignReference('RHY-2026-000001');
        self::assertSame('RHY-2026-000001', $order->getReference());

        $this->expectException(\LogicException::class);
        $order->assignReference('RHY-2026-000002');
    }

    public function testUnFormatInvalideEstRefuse(): void
    {
        $this->expectException(\LogicException::class);
        (new Order(Fabrique::utilisateur()))->assignReference('ABC-1');
    }

    public function testLeNombreDArticlesEstLaSommeDesQuantites(): void
    {
        $order = new Order(Fabrique::utilisateur());
        $order->addItem(Fabrique::produit('A', 1000), 2);
        $order->addItem(Fabrique::produit('B', 500), 3);

        self::assertSame(5, $order->getItemCount());
    }
}
