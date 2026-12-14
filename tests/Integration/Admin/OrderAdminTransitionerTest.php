<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\Admin\OrderAdminTransitioner;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class OrderAdminTransitionerTest extends IntegrationTestCase
{
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function transitioner(): OrderAdminTransitioner
    {
        return static::getContainer()->get(OrderAdminTransitioner::class);
    }

    private function produit(int $stock = 10): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 5_000, 'stock' => $stock, 'imageFilename' => null]);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    /**
     * Commande amenée à l'état voulu uniquement via le workflow.
     *
     * @param list<string> $transitions
     */
    private function commande(array $transitions, ?Product $produit = null): Order
    {
        $produit ??= $this->produit();
        $commande = OrderFactory::createOne(['reference' => 'RHY-2026-000001', 'lines' => [[$produit, 2]]]);
        foreach ($transitions as $transition) {
            $this->workflow()->apply($commande, $transition, 'pay' === $transition ? ['payment_reference' => 'FAKE-TEST-1'] : []);
        }
        $this->em()->flush();

        return $commande;
    }

    public function testExpedierUneCommandePayeeLaPasseEnExpediee(): void
    {
        $commande = $this->commande(['checkout', 'pay']);

        $this->transitioner()->apply($commande, 'ship');

        self::assertSame(OrderStatus::Shipped, $commande->getMarking(), 'La commande doit être expédiée.');
    }

    public function testRembourserUneCommandePayeeLaPasseEnRemboursee(): void
    {
        $produit = $this->produit(10);
        $commande = $this->commande(['checkout', 'pay'], $produit);
        $stockApresPaiement = $this->stock($produit);

        $this->transitioner()->apply($commande, 'refund');

        self::assertSame(OrderStatus::Refunded, $commande->getMarking());
        self::assertSame($stockApresPaiement, $this->stock($produit), 'Le remboursement ne doit pas modifier le stock.');
    }

    public function testRembourserUneCommandeExpedieeLaPasseEnRemboursee(): void
    {
        $produit = $this->produit(10);
        $commande = $this->commande(['checkout', 'pay', 'ship'], $produit);
        $stockAvant = $this->stock($produit);

        $this->transitioner()->apply($commande, 'refund');

        self::assertSame(OrderStatus::Refunded, $commande->getMarking());
        self::assertSame($stockAvant, $this->stock($produit), 'Le remboursement ne doit pas modifier le stock.');
    }

    public function testAnnulerUneCommandeEnAttenteLaPasseEnAnnulee(): void
    {
        $commande = $this->commande(['checkout']);

        $this->transitioner()->apply($commande, 'cancel');

        self::assertSame(OrderStatus::Cancelled, $commande->getMarking());
    }

    public function testAnnulerUneCommandePayeeEstRefuse(): void
    {
        $commande = $this->commande(['checkout', 'pay']);

        try {
            $this->transitioner()->apply($commande, 'cancel');
            self::fail('L\'annulation d\'une commande payée doit être refusée.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString('impossible', $e->getMessage());
        }

        self::assertSame(OrderStatus::Paid, $commande->getMarking(), 'La commande doit rester payée.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function transitionsHorsListeBlanche(): iterable
    {
        yield 'checkout' => ['checkout'];
        yield 'pay' => ['pay'];
        yield 'inconnue' => ['inexistante'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('transitionsHorsListeBlanche')]
    public function testLesTransitionsHorsListeBlancheSontRefusees(string $transition): void
    {
        $commande = $this->commande([]);

        try {
            $this->transitioner()->apply($commande, $transition, 'pay' === $transition ? ['payment_reference' => 'FAKE-TEST-1'] : []);
            self::fail('La transition doit être refusée.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString('n\'est pas autorisée depuis le back-office', $e->getMessage());
        }

        self::assertSame(OrderStatus::Cart, $commande->getMarking(), 'Le statut ne doit pas changer.');
        self::assertFalse($this->transitioner()->canApply($commande, $transition), 'canApply doit refuser.');
    }

    public function testUneTransitionImpossibleDepuisLEtatCourantEstRefusee(): void
    {
        $commande = $this->commande(['checkout']);

        try {
            $this->transitioner()->apply($commande, 'ship');
            self::fail('Expédier une commande non payée doit être refusé.');
        } catch (OrderTransitionException $e) {
            self::assertStringContainsString('impossible', $e->getMessage());
        }

        self::assertSame(OrderStatus::PendingPayment, $commande->getMarking());
        self::assertFalse($this->transitioner()->canApply($commande, 'ship'));
    }
}
