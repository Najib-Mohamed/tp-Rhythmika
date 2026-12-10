<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Service\OrderReferenceGenerator;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\MockClock;

final class OrderReferenceGeneratorIntegrationTest extends IntegrationTestCase
{
    private function connexion(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function generateur(string $date = '2026-12-10 10:00:00'): OrderReferenceGenerator
    {
        return new OrderReferenceGenerator($this->connexion(), new MockClock($date));
    }

    public function testLesNumerosSontConsecutifsEtBienFormates(): void
    {
        $generateur = $this->generateur();

        $this->connexion()->beginTransaction();
        $references = [$generateur->next(), $generateur->next(), $generateur->next()];
        $this->connexion()->commit();

        self::assertSame(['RHY-2026-000001', 'RHY-2026-000002', 'RHY-2026-000003'], $references);
    }

    public function testLeRollbackRendLeNumero(): void
    {
        $generateur = $this->generateur();

        $this->connexion()->beginTransaction();
        $annulee = $generateur->next();
        $this->connexion()->rollBack();

        $this->connexion()->beginTransaction();
        $suivante = $generateur->next();
        $this->connexion()->commit();

        self::assertSame('RHY-2026-000001', $annulee);
        self::assertSame($annulee, $suivante, 'Un numéro annulé par rollback doit être rendu (pas de trou).');
    }

    public function testHorsTransactionUneLogicExceptionEstLevee(): void
    {
        $this->expectException(\LogicException::class);
        $this->generateur()->next();
    }

    public function testLeCompteurRepartAUnAuChangementDAnnee(): void
    {
        $this->connexion()->beginTransaction();
        $this->generateur('2026-12-31 23:59:00')->next();
        $this->generateur('2026-12-31 23:59:30')->next();
        $nouvelleAnnee = $this->generateur('2027-01-01 00:00:00')->next();
        $ancienneAnnee = $this->generateur('2026-12-31 23:59:59')->next();
        $this->connexion()->commit();

        self::assertSame('RHY-2027-000001', $nouvelleAnnee);
        self::assertSame('RHY-2026-000003', $ancienneAnnee, 'Le compteur de 2026 doit continuer indépendamment.');
    }
}
