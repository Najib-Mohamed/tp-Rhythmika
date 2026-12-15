<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PaymentOutcome;
use App\Service\PaymentService;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

/**
 * Verrou optimiste : Product::$version (#[ORM\Version]).
 */
final class ProductVersionTest extends IntegrationTestCase
{
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function produit(int $stock = 10): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 5_000, 'stock' => $stock, 'imageFilename' => null]);
    }

    private function versionEnBase(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT version FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    public function testUnNouveauProduitCommenceALaVersionUn(): void
    {
        $produit = $this->produit();

        self::assertSame(1, $produit->getVersion());
        self::assertSame(1, $this->versionEnBase($produit));
    }

    public function testLaVersionEstIncrementeeApresChaqueMiseAJour(): void
    {
        $produit = $this->produit();

        $produit->setStock(3);
        $this->em()->flush();
        self::assertSame(2, $produit->getVersion(), 'La version de l\'entité doit suivre le flush.');
        self::assertSame(2, $this->versionEnBase($produit));

        $produit->setPriceInCents(6_000);
        $this->em()->flush();
        self::assertSame(3, $this->versionEnBase($produit));
    }

    public function testUnFlushSansChangementNIncrementePasLaVersion(): void
    {
        $produit = $this->produit();

        $this->em()->flush();

        self::assertSame(1, $this->versionEnBase($produit), 'Aucune mise à jour : pas d\'incrément.');
    }

    public function testLePaiementIncrementeLaVersionDuProduitEtReussit(): void
    {
        $produit = $this->produit(10);
        $commande = OrderFactory::createOne(['reference' => 'RHY-2026-000001', 'lines' => [[$produit, 2]]]);
        $this->workflow()->apply($commande, 'checkout');
        $this->em()->flush();
        $versionAvant = $this->versionEnBase($produit);

        static::getContainer()->get(PaymentService::class)->handle($commande, PaymentOutcome::Success);

        $this->em()->clear();
        self::assertSame(OrderStatus::Paid, $this->em()->find(Order::class, $commande->getId())->getStatus(), 'Le paiement doit passer malgré le verrou optimiste.');
        self::assertGreaterThan($versionAvant, $this->versionEnBase($produit), 'Le décrément de stock incrémente la version.');
        self::assertSame(8, $this->em()->find(Product::class, $produit->getId())->getStock());
    }

    public function testUnVerrouAvecLaVersionCouranteReussit(): void
    {
        $produit = $this->produit();

        $this->em()->lock($produit, LockMode::OPTIMISTIC, $produit->getVersion());

        $this->addToAssertionCount(1);
    }

    public function testUnVerrouAvecUneVersionObsoleteLeveUneOptimisticLockException(): void
    {
        $produit = $this->produit();
        $versionOuverte = $produit->getVersion();
        // Un paiement ou un autre administrateur modifie le produit entre-temps.
        $produit->setStock(1);
        $this->em()->flush();

        $this->expectException(OptimisticLockException::class);

        $this->em()->lock($produit, LockMode::OPTIMISTIC, $versionOuverte);
    }

    public function testUneEcritureConcurrenteDetecteeAuFlushLeveUneOptimisticLockException(): void
    {
        $produit = $this->produit();
        // Écriture concurrente directe en base : la version de l'entité en mémoire est désormais périmée.
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 99, version = version + 1 WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
        $produit->setStock(5);

        try {
            $this->em()->flush();
            self::fail('Le flush d\'une entité périmée doit être refusé.');
        } catch (OptimisticLockException) {
            self::assertSame(99, (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]), 'L\'écriture concurrente ne doit pas être écrasée.');
        }
    }
}
