<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Enum\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderPaiementTest extends TestCase
{
    private function commande(OrderStatus $statut): Order
    {
        $commande = new Order(Fabrique::utilisateur());
        $commande->setMarking($statut);

        return $commande;
    }

    public function testLePaiementEstEnregistreSurUneCommandeEnAttente(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);
        $date = new \DateTimeImmutable('2026-12-10 10:00:00');

        $commande->recordPayment('FAKE-ABC', $date);

        self::assertSame('FAKE-ABC', $commande->getPaymentReference());
        self::assertSame($date, $commande->getPaidAt());
    }

    public function testUneCommandeNonPaidNAUnePasDeReferenceDePaiement(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);

        self::assertNull($commande->getPaymentReference());
        self::assertNull($commande->getPaidAt());
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsRefuses(): iterable
    {
        foreach ([OrderStatus::Cart, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsRefuses')]
    public function testLePaiementEstRefuseHorsPendingPayment(OrderStatus $statut): void
    {
        $commande = $this->commande($statut);

        $this->expectException(\LogicException::class);
        $commande->recordPayment('FAKE-ABC', new \DateTimeImmutable());
    }

    public function testUnPaiementDejaEnregistreNePeutPasEtreEcrase(): void
    {
        $commande = $this->commande(OrderStatus::PendingPayment);
        $commande->recordPayment('FAKE-1', new \DateTimeImmutable());

        try {
            $commande->recordPayment('FAKE-2', new \DateTimeImmutable());
            self::fail('Un second enregistrement doit être refusé.');
        } catch (\LogicException) {
            self::assertSame('FAKE-1', $commande->getPaymentReference(), 'La première référence doit être conservée.');
        }
    }
}
