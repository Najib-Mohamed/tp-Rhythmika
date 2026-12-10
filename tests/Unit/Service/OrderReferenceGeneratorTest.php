<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\OrderReferenceGenerator;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class OrderReferenceGeneratorTest extends TestCase
{
    public function testLaReferenceEstFormateeAvecAnneeEtSixChiffres(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchOne')->willReturn(42);

        $generator = new OrderReferenceGenerator($connection, new MockClock('2026-12-10 10:00:00'));

        self::assertSame('RHY-2026-000042', $generator->next());
    }

    public function testUneTransactionEstObligatoire(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);

        $this->expectException(\LogicException::class);
        (new OrderReferenceGenerator($connection, new MockClock()))->next();
    }
}
