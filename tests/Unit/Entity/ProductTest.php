<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Exception\InsufficientStockException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class ProductTest extends TestCase
{
    public function testLIdentifiantEstUnUuidV7DesLaConstruction(): void
    {
        self::assertInstanceOf(UuidV7::class, Fabrique::produit()->getId());
    }

    public function testDecrementationNominale(): void
    {
        $produit = Fabrique::produit(stock: 10);

        $produit->decrementStock(4);

        self::assertSame(6, $produit->getStock());
    }

    public function testDecrementationJusquAZeroEstAutorisee(): void
    {
        $produit = Fabrique::produit(stock: 3);

        $produit->decrementStock(3);

        self::assertSame(0, $produit->getStock());
        self::assertFalse($produit->isAvailable(), 'Un produit à stock 0 n\'est pas disponible.');
    }

    public function testStockInsuffisantLeveUneException(): void
    {
        $produit = Fabrique::produit(stock: 2);

        try {
            $produit->decrementStock(3);
            self::fail('InsufficientStockException attendue.');
        } catch (InsufficientStockException) {
            self::assertSame(2, $produit->getStock(), 'Le stock ne doit pas bouger en cas d\'échec.');
        }
    }

    public function testQuantiteNulleOuNegativeEstRefusee(): void
    {
        $produit = Fabrique::produit(stock: 5);

        foreach ([0, -1] as $quantite) {
            try {
                $produit->decrementStock($quantite);
                self::fail(\sprintf('La quantité %d aurait dû être refusée.', $quantite));
            } catch (\InvalidArgumentException) {
                self::assertSame(5, $produit->getStock());
            }
        }
    }

    public function testReapprovisionnementRefuseUneQuantiteNonPositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Fabrique::produit()->increaseStock(0);
    }
}
