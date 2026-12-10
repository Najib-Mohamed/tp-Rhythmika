<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Enum\OrderStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class OrderTest extends TestCase
{
    public function testUneNouvelleCommandeEstUnPanierVide(): void
    {
        $commande = new Order(Fabrique::utilisateur());

        self::assertSame(OrderStatus::Cart, $commande->getStatus());
        self::assertSame(0, $commande->getTotalInCents());
        self::assertCount(0, $commande->getItems());
        self::assertInstanceOf(UuidV7::class, $commande->getId(), 'L\'identifiant doit être un UUIDv7 dès la construction.');
    }

    public function testLeTotalEstLaSommeDesLignesEnCentimes(): void
    {
        $commande = new Order(Fabrique::utilisateur());

        $commande->addItem(Fabrique::produit('A', 1999, 5, 'a'), 3);
        $commande->addItem(Fabrique::produit('B', 1, 5, 'b'), 7);

        self::assertCount(2, $commande->getItems());
        self::assertSame(5997 + 7, $commande->getTotalInCents(), 'Aucun arrondi flottant : 3 x 1999 + 7 x 1.');
    }

    public function testQuantiteInferieureAUnEstRefusee(): void
    {
        $commande = new Order(Fabrique::utilisateur());

        $this->expectException(\LogicException::class);
        $commande->addItem(Fabrique::produit(), 0);
    }

    public function testQuantiteNegativeEstRefusee(): void
    {
        $commande = new Order(Fabrique::utilisateur());

        $this->expectException(\LogicException::class);
        $commande->addItem(Fabrique::produit(), -2);
    }

    public function testUnProduitDejaPresentEstRefuse(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $produit = Fabrique::produit();
        $commande->addItem($produit, 1);

        try {
            $commande->addItem($produit, 2);
            self::fail('Un doublon de produit aurait dû être refusé.');
        } catch (\LogicException) {
            self::assertCount(1, $commande->getItems());
            self::assertSame(15900, $commande->getTotalInCents(), 'Le total ne doit pas changer après un refus.');
        }
    }

    public function testLesLignesSontRefuseesHorsStatutPanier(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $commande->setMarking(OrderStatus::PendingPayment);

        $this->expectException(\LogicException::class);
        $commande->addItem(Fabrique::produit(), 1);
    }
}
