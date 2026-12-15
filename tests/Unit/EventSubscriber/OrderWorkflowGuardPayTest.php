<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\OrderStatus;
use App\EventSubscriber\OrderWorkflowGuardSubscriber;
use App\Tests\Unit\Entity\Fabrique;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class OrderWorkflowGuardPayTest extends TestCase
{
    private function evenement(Order $commande): GuardEvent
    {
        $commande->setMarking(OrderStatus::PendingPayment);
        $event = new GuardEvent($commande, new Marking(['pending_payment' => 1]), new Transition('pay', 'pending_payment', 'paid'));
        new OrderWorkflowGuardSubscriber()->onGuardPay($event);

        return $event;
    }

    /**
     * @return list<string>
     */
    private function codes(GuardEvent $event): array
    {
        return array_map(static fn ($b): string => $b->getCode(), iterator_to_array($event->getTransitionBlockerList()));
    }

    public function testUnStockSuffisantNeBloquePas(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $commande->addItem(Fabrique::produit('A', 1000, 3), 3);

        self::assertFalse($this->evenement($commande)->isBlocked(), 'Stock exactement égal à la quantité : paiement possible.');
    }

    public function testUnStockInsuffisantBloque(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $commande->addItem(Fabrique::produit('A', 1000, 2), 3);

        $event = $this->evenement($commande);

        self::assertTrue($event->isBlocked());
        self::assertSame(['insufficient_stock'], $this->codes($event));
    }

    public function testUnProduitSupprimeBloque(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $ligne = $commande->addItem(Fabrique::produit('A', 1000, 5), 1);
        $propriete = new \ReflectionProperty(OrderItem::class, 'product');
        $propriete->setValue($ligne, null);

        $event = $this->evenement($commande);

        self::assertSame(['product_removed'], $this->codes($event));
    }

    public function testChaqueLigneProblematiqueEstSignalee(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $commande->addItem(Fabrique::produit('A', 1000, 1, 'a'), 2);
        $commande->addItem(Fabrique::produit('B', 1000, 1, 'b'), 5);
        $commande->addItem(Fabrique::produit('C', 1000, 9, 'c'), 1);

        self::assertCount(2, $this->codes($this->evenement($commande)));
    }

    public function testUnProduitDesactiveBloqueAvecLeCodeProductInactive(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $produit = Fabrique::produit('A', 1000, 5);
        $commande->addItem($produit, 1);
        $produit->setIsActive(false);

        $event = $this->evenement($commande);

        self::assertTrue($event->isBlocked(), 'Un produit désactivé doit bloquer le paiement.');
        self::assertSame(['product_inactive'], $this->codes($event));
    }

    public function testUnPrixModifieBloqueAvecLeCodePriceChanged(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $produit = Fabrique::produit('A', 1000, 5);
        $commande->addItem($produit, 1);
        $produit->setPriceInCents(1001);

        $event = $this->evenement($commande);

        self::assertTrue($event->isBlocked(), 'Un prix différent de celui de la ligne doit bloquer le paiement.');
        self::assertSame(['price_changed'], $this->codes($event));
    }

    public function testUnPrixBaisseBloqueAussi(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $produit = Fabrique::produit('A', 1000, 5);
        $commande->addItem($produit, 1);
        $produit->setPriceInCents(999);

        self::assertSame(['price_changed'], $this->codes($this->evenement($commande)), 'Toute variation de prix (même à la baisse) bloque.');
    }

    public function testUnProduitDesactiveEtDePrixModifieNeProduitQueLeBlocageInactif(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $produit = Fabrique::produit('A', 1000, 5);
        $commande->addItem($produit, 1);
        $produit->setIsActive(false)->setPriceInCents(2000);

        self::assertSame(['product_inactive'], $this->codes($this->evenement($commande)), 'Un seul blocage par ligne, le plus prioritaire.');
    }

    public function testUnPrixRevenuALaValeurDeLaLigneNeBloquePas(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $produit = Fabrique::produit('A', 1000, 5);
        $commande->addItem($produit, 1);
        $produit->setPriceInCents(1500)->setPriceInCents(1000);

        self::assertFalse($this->evenement($commande)->isBlocked(), 'Prix revenu à la valeur de la ligne : paiement possible.');
    }
}
