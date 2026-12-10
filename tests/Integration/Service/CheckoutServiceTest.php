<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\CheckoutException;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CheckoutService;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class CheckoutServiceTest extends IntegrationTestCase
{
    private function checkout(): CheckoutService
    {
        return static::getContainer()->get(CheckoutService::class);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function nombreDeCommandes(): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    private function produit(string $nom = 'Cajon', int $prix = 12_500, int $stock = 10, ?string $image = 'cajon.jpg'): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'imageFilename' => $image]);
    }

    private function client(): User
    {
        return UserFactory::createOne();
    }

    public function testCreeUneCommandeEnAttenteDePaiementAvecSnapshotEtTotal(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10, 'cajon.jpg');
        $bongos = $this->produit('Bongos', 4_990, 10, null);
        $this->panier()->add($cajon, 2);
        $this->panier()->add($bongos, 1);

        $commande = $this->checkout()->placeOrder($this->client());

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertMatchesRegularExpression('/^RHY-\d{4}-000001$/', (string) $commande->getReference());
        self::assertCount(2, $commande->getItems());
        // 2 x 125,00 + 49,90 = 299,90 € = 29 990 centimes.
        self::assertSame(29_990, $commande->getTotalInCents());

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus(), 'La commande doit être persistée.');
        $lignes = [];
        foreach ($relue->getItems() as $item) {
            $lignes[$item->getProductName()] = [$item->getProductImage(), $item->getUnitPriceInCents(), $item->getQuantity()];
        }
        self::assertSame(['Cajon' => ['cajon.jpg', 12_500, 2], 'Bongos' => [null, 4_990, 1]], $lignes);
    }

    public function testLePanierResteIntactApresLeCheckout(): void
    {
        $cajon = $this->produit();
        $this->panier()->add($cajon, 3);

        $this->checkout()->placeOrder($this->client());

        self::assertSame([$cajon->getId()->toRfc4122() => 3], $this->panier()->getQuantities());
    }

    public function testUnPanierVideLeveUneException(): void
    {
        $this->expectException(CheckoutException::class);
        $this->expectExceptionMessage('Votre panier est vide.');
        $this->checkout()->placeOrder($this->client());
    }

    public function testUnProduitDesactiveLeveCartChangedSansCreerDeCommande(): void
    {
        $produit = $this->produit();
        $this->panier()->add($produit, 1);
        $produit->setIsActive(false);
        $this->em()->flush();

        try {
            $this->checkout()->placeOrder($this->client());
            self::fail('Un produit désactivé doit empêcher la commande.');
        } catch (CheckoutException $e) {
            self::assertStringContainsString('mis à jour', $e->getMessage());
        }
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
    }

    public function testUnStockReduitLeveCartChangedSansCreerDeCommande(): void
    {
        $produit = $this->produit('Cajon', 12_500, 5);
        $this->panier()->add($produit, 5);
        $produit->decrementStock(3);
        $this->em()->flush();

        try {
            $this->checkout()->placeOrder($this->client());
            self::fail('Un stock réduit doit empêcher la commande.');
        } catch (CheckoutException $e) {
            self::assertStringContainsString('mis à jour', $e->getMessage());
        }
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
    }

    public function testUnSecondCheckoutIdentiqueRenvoieLaMemeCommande(): void
    {
        $this->panier()->add($this->produit(), 2);
        $client = $this->client();

        $premiere = $this->checkout()->placeOrder($client);
        $seconde = $this->checkout()->placeOrder($client);

        self::assertTrue($premiere->getId()->equals($seconde->getId()), 'Le même id doit être renvoyé.');
        self::assertSame(1, $this->nombreDeCommandes());
    }

    public function testUnContenuDifferentAnnuleLAncienneCommandeEtEnCreeUneNouvelle(): void
    {
        $cajon = $this->produit();
        $this->panier()->add($cajon, 1);
        $client = $this->client();
        $ancienne = $this->checkout()->placeOrder($client);

        $this->panier()->setQuantity($cajon->getId(), 2);
        $nouvelle = $this->checkout()->placeOrder($client);

        self::assertFalse($ancienne->getId()->equals($nouvelle->getId()));
        self::assertSame(OrderStatus::Cancelled, $ancienne->getStatus(), 'L\'ancienne commande doit être annulée.');
        self::assertSame(OrderStatus::PendingPayment, $nouvelle->getStatus());
        self::assertSame(2, $this->nombreDeCommandes());
        self::assertNotSame($ancienne->getReference(), $nouvelle->getReference());
    }

    public function testUneCommandePayeeEntreTempsNEstJamaisAnnulee(): void
    {
        $cajon = $this->produit();
        $this->panier()->add($cajon, 1);
        $client = $this->client();
        $ancienne = $this->checkout()->placeOrder($client);
        $idAncienne = $ancienne->getId();
        // Un paiement concurrent passe la commande à « paid » par une autre voie ; l'entité en mémoire est périmée.
        $this->em()->getConnection()->executeStatement(
            'UPDATE orders SET status = :status, paid_at = NOW() WHERE id = :id',
            ['status' => OrderStatus::Paid->value, 'id' => $idAncienne->toBinary()],
        );
        self::assertSame(OrderStatus::PendingPayment, $ancienne->getStatus());

        $this->panier()->setQuantity($cajon->getId(), 2);
        $nouvelle = $this->checkout()->placeOrder($client);

        self::assertFalse($idAncienne->equals($nouvelle->getId()));
        self::assertSame(
            OrderStatus::Paid->value,
            $this->em()->getConnection()->fetchOne('SELECT status FROM orders WHERE id = :id', ['id' => $idAncienne->toBinary()]),
            'La commande payée ne doit pas être annulée.',
        );
        self::assertSame(OrderStatus::PendingPayment, $nouvelle->getStatus());
    }

    public function testUnChangementDePrixApresLeCheckoutNeModifiePasLaLigne(): void
    {
        $produit = $this->produit('Cajon', 12_500);
        $this->panier()->add($produit, 2);
        $commande = $this->checkout()->placeOrder($this->client());

        $produit->setPriceInCents(99_999)->setName('Renommé');
        $this->em()->flush();
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $commande->getId());
        $item = $relue->getItems()->first();
        self::assertSame(12_500, $item->getUnitPriceInCents(), 'Le prix de la ligne est figé.');
        self::assertSame('Cajon', $item->getProductName());
        self::assertSame(25_000, $relue->getTotalInCents());
    }
}
