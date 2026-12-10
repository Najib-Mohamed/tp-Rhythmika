<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    public function testLeSnapshotCopieNomImagePrixEtQuantite(): void
    {
        $produit = Fabrique::produit('Cajón CP 4000', 15900);
        $produit->setImageFilename('cajon.jpg');

        $ligne = OrderItem::snapshot(new Order(Fabrique::utilisateur()), $produit, 3);

        self::assertSame('Cajón CP 4000', $ligne->getProductName());
        self::assertSame('cajon.jpg', $ligne->getProductImage());
        self::assertSame(15900, $ligne->getUnitPriceInCents());
        self::assertSame(3, $ligne->getQuantity());
        self::assertSame(47700, $ligne->getLineTotalInCents(), 'Le total de ligne est calculé en centimes entiers.');
    }

    public function testLeSnapshotResteFigeQuandLeProduitChange(): void
    {
        $produit = Fabrique::produit('Cajón CP 4000', 15900);
        $produit->setImageFilename('ancienne.jpg');
        $ligne = OrderItem::snapshot(new Order(Fabrique::utilisateur()), $produit, 2);

        $produit->setName('Autre nom')->setPriceInCents(99999)->setImageFilename('nouvelle.jpg');

        self::assertSame('Cajón CP 4000', $ligne->getProductName(), 'Le nom doit rester celui de l\'achat.');
        self::assertSame('ancienne.jpg', $ligne->getProductImage(), 'L\'image doit rester celle de l\'achat.');
        self::assertSame(15900, $ligne->getUnitPriceInCents(), 'Le prix unitaire doit rester celui de l\'achat.');
        self::assertSame(31800, $ligne->getLineTotalInCents());
    }
}
