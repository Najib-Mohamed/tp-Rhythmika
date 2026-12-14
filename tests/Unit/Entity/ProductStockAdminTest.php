<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class ProductStockAdminTest extends TestCase
{
    public function testSetStockRemplaceLaValeurEtRetourneLInstance(): void
    {
        $produit = Fabrique::produit(stock: 10);

        $retour = $produit->setStock(4);

        self::assertSame($produit, $retour, 'setStock doit être fluide.');
        self::assertSame(4, $produit->getStock(), 'Le stock doit être remplacé, pas additionné.');
    }

    public function testSetStockAZeroRendLeProduitIndisponible(): void
    {
        $produit = Fabrique::produit(stock: 10);

        $produit->setStock(0);

        self::assertSame(0, $produit->getStock());
        self::assertFalse($produit->isAvailable(), 'Un produit à stock 0 n\'est pas disponible.');
    }

    public function testUnStockNegatifEstRejeteParLaValidation(): void
    {
        $produit = Fabrique::produit(stock: 10);
        $produit->setStock(-1);

        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $erreurs = $validateur->validateProperty($produit, 'stock');

        self::assertCount(1, $erreurs, 'Un stock négatif doit violer PositiveOrZero.');
        self::assertSame('Le stock ne peut pas être négatif.', $erreurs[0]->getMessage());
    }
}
