<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\PaymentException;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PaymentOutcome;
use App\Service\PaymentService;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class PaymentServiceTest extends IntegrationTestCase
{
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function paiement(): PaymentService
    {
        return static::getContainer()->get(PaymentService::class);
    }

    private function produit(string $nom, int $prix, int $stock): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'imageFilename' => null]);
    }

    /**
     * Commande « pending_payment » obtenue uniquement via le workflow.
     *
     * @param list<array{Product, int}> $lignes
     */
    private function commandeEnAttente(array $lignes, string $reference = 'RHY-2026-000001'): Order
    {
        $commande = OrderFactory::createOne(['reference' => $reference, 'lines' => $lignes]);
        $this->workflow()->apply($commande, 'checkout');
        $this->em()->flush();

        return $commande;
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    public function testLeSuccesPasseLaCommandeEnPayeeEtEnregistreLePaiement(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10);
        $commande = $this->commandeEnAttente([[$cajon, 3]]);

        $this->paiement()->handle($commande, PaymentOutcome::Success);

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Paid, $relue->getStatus());
        self::assertNotNull($relue->getPaidAt(), 'La date de paiement doit être renseignée.');
        self::assertMatchesRegularExpression('/^FAKE-[0-9A-F]{16}$/', (string) $relue->getPaymentReference());
        self::assertSame(7, $this->stock($cajon), 'Le stock doit être décrémenté de la quantité commandée.');
        self::assertSame(37_500, $relue->getTotalInCents());
    }

    public function testLeSuccesEnvoieUnEmailAuClient(): void
    {
        $commande = $this->commandeEnAttente([[$this->produit('Cajon', 12_500, 10), 1]], 'RHY-2026-000042');

        $this->paiement()->handle($commande, PaymentOutcome::Success);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', $commande->getCustomer()->getEmail());
        self::assertEmailSubjectContains($email, 'RHY-2026-000042');
    }

    public function testLeSuccesViderLePanierDeLaSession(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10);
        $this->panier()->add($cajon, 2);
        $commande = $this->commandeEnAttente([[$cajon, 2]]);
        self::assertSame(2, $this->panier()->count());

        $this->paiement()->handle($commande, PaymentOutcome::Success);

        self::assertSame(0, $this->panier()->count(), 'Le panier doit être vidé après un paiement réussi.');
    }

    public function testLEchecLaisseLaCommandeEnAttenteSansEffetDeBord(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10);
        $this->panier()->add($cajon, 1);
        $commande = $this->commandeEnAttente([[$cajon, 1]]);

        $this->paiement()->handle($commande, PaymentOutcome::Failure);

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertNull($relue->getPaidAt());
        self::assertNull($relue->getPaymentReference());
        self::assertSame(10, $this->stock($cajon), 'Le stock ne doit pas bouger après un échec.');
        self::assertSame(1, $this->panier()->count(), 'Le panier est conservé après un échec.');
        self::assertEmailCount(0);
    }

    public function testLAbandonAnnuleLaCommandeEtConserveLePanier(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10);
        $this->panier()->add($cajon, 1);
        $commande = $this->commandeEnAttente([[$cajon, 1]]);

        $this->paiement()->handle($commande, PaymentOutcome::Abandoned);

        $this->em()->clear();
        self::assertSame(OrderStatus::Cancelled, $this->em()->find(Order::class, $commande->getId())->getStatus());
        self::assertSame(10, $this->stock($cajon));
        self::assertSame(1, $this->panier()->count());
        self::assertEmailCount(0);
    }

    public function testUnDoublePaiementEstRefuseSansSecondDecrementNiSecondEmail(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10);
        $commande = $this->commandeEnAttente([[$cajon, 2]]);
        $this->paiement()->handle($commande, PaymentOutcome::Success);
        $referenceInitiale = $commande->getPaymentReference();

        try {
            $this->paiement()->handle($commande, PaymentOutcome::Success);
            self::fail('Le second paiement doit être refusé.');
        } catch (PaymentException) {
        }

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Paid, $relue->getStatus());
        self::assertSame($referenceInitiale, $relue->getPaymentReference(), 'La référence de paiement ne doit pas être écrasée.');
        self::assertSame(8, $this->stock($cajon), 'Le stock ne doit être décrémenté qu\'une fois.');
        self::assertEmailCount(1);
    }

    public function testUneCommandeAnnuleeNePeutPasEtrePayee(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10);
        $commande = $this->commandeEnAttente([[$cajon, 1]]);
        $this->paiement()->handle($commande, PaymentOutcome::Abandoned);

        $this->expectException(PaymentException::class);
        try {
            $this->paiement()->handle($commande, PaymentOutcome::Success);
        } finally {
            self::assertSame(10, $this->stock($cajon));
            self::assertEmailCount(0);
        }
    }

    public function testUnStockInsuffisantBloqueLePaiementSansRienModifier(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 5);
        $bongos = $this->produit('Bongos', 4_990, 5);
        $commande = $this->commandeEnAttente([[$cajon, 2], [$bongos, 3]]);
        // Un autre client a vidé le stock des bongos entre la commande et le paiement.
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 1 WHERE id = :id', ['id' => $bongos->getId()->toBinary()]);
        $this->em()->clear();
        $commande = $this->em()->find(Order::class, $commande->getId());

        try {
            $this->paiement()->handle($commande, PaymentOutcome::Success);
            self::fail('Le paiement doit être bloqué.');
        } catch (PaymentException $e) {
            self::assertStringContainsString('Bongos', $e->getMessage());
        }

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertNull($relue->getPaidAt());
        self::assertSame(5, $this->stock($cajon), 'Aucun décrément partiel : le premier produit reste intact.');
        self::assertSame(1, $this->stock($bongos));
        self::assertEmailCount(0);
    }

    public function testUnProduitSupprimeBloqueLePaiement(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 5);
        $commande = $this->commandeEnAttente([[$cajon, 1]]);
        $this->em()->getConnection()->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $cajon->getId()->toBinary()]);
        $this->em()->clear();
        $commande = $this->em()->find(Order::class, $commande->getId());

        try {
            $this->paiement()->handle($commande, PaymentOutcome::Success);
            self::fail('Le paiement doit être bloqué.');
        } catch (PaymentException $e) {
            self::assertStringContainsString('Cajon', $e->getMessage());
        }

        $this->em()->clear();
        self::assertSame(OrderStatus::PendingPayment, $this->em()->find(Order::class, $commande->getId())->getStatus());
        self::assertEmailCount(0);
    }

    public function testLeSnapshotDeLaLigneResteFigeApresLePaiement(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 5);
        $commande = $this->commandeEnAttente([[$cajon, 1]]);
        $this->paiement()->handle($commande, PaymentOutcome::Success);

        $this->em()->clear();
        $cajon = $this->em()->find(Product::class, $cajon->getId());
        $cajon->setName('Cajon renommé');
        $cajon->setPriceInCents(99_900);
        $this->em()->flush();
        $this->em()->clear();

        $ligne = $this->em()->find(Order::class, $commande->getId())->getItems()->first();
        self::assertSame('Cajon', $ligne->getProductName());
        self::assertSame(12_500, $ligne->getUnitPriceInCents());
    }

    public function testUneTransactionEchoueeNEnvoieAucunEmailEtLaFileNEstPasConservee(): void
    {
        $cajon = $this->produit('Cajon', 12_500, 10);
        $commande = $this->commandeEnAttente([[$cajon, 1]]);
        // Écouteur tardif qui échoue après le subscriber de stock/email : la transaction est annulée.
        $ecouteur = static function (): void {
            throw new \RuntimeException('Échec simulé pendant la transaction');
        };
        $dispatcher = static::getContainer()->get('event_dispatcher');
        $dispatcher->addListener('workflow.order_process.completed.pay', $ecouteur, -100);

        try {
            $this->paiement()->handle($commande, PaymentOutcome::Success);
            self::fail('La transaction doit échouer.');
        } catch (\RuntimeException) {
        }
        $dispatcher->removeListener('workflow.order_process.completed.pay', $ecouteur);

        // Doctrine ferme l'EntityManager après l'échec : les vérifications passent par DBAL.
        self::assertEmailCount(0);
        $statut = $this->em()->getConnection()->fetchOne('SELECT status FROM orders WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
        self::assertSame(OrderStatus::PendingPayment->value, $statut);
        self::assertSame(10, $this->stock($cajon), 'Le décrément doit être annulé avec la transaction.');
    }

    public function testLEmailPartUneSeuleFoisApresLeCommit(): void
    {
        $commande = $this->commandeEnAttente([[$this->produit('Cajon', 12_500, 10), 1]]);

        $this->paiement()->handle($commande, PaymentOutcome::Success);

        self::assertEmailCount(1);
        $this->em()->clear();
        self::assertSame(OrderStatus::Paid, $this->em()->find(Order::class, $commande->getId())->getStatus());
    }

    public function testUnPaiementSurCommandeNonEnAttenteRenvoieUnMessageFrancais(): void
    {
        $commande = $this->commandeEnAttente([[$this->produit('Cajon', 12_500, 10), 1]]);
        $this->paiement()->handle($commande, PaymentOutcome::Abandoned);

        try {
            $this->paiement()->handle($commande, PaymentOutcome::Success);
            self::fail('Le paiement doit être refusé.');
        } catch (PaymentException $e) {
            self::assertSame('Cette commande ne peut plus être payée.', $e->getMessage());
        }
    }
}
