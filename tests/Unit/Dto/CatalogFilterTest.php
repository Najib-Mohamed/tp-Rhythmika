<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CatalogFilter;
use PHPUnit\Framework\TestCase;

final class CatalogFilterTest extends TestCase
{
    public function testPrixMaxEstConvertiEnCentimesEntiers(): void
    {
        self::assertSame(20000, (new CatalogFilter(prixMax: 200))->prixMaxEnCentimes());
        self::assertSame(100, (new CatalogFilter(prixMax: 1))->prixMaxEnCentimes());
    }

    public function testSansPrixMaxLeBudgetEstNul(): void
    {
        self::assertNull((new CatalogFilter())->prixMaxEnCentimes());
    }

    public function testUneCategorieVideEquivautAAucunFiltre(): void
    {
        self::assertNull((new CatalogFilter(categorie: ''))->categorie);
        self::assertSame('cymbales', (new CatalogFilter(categorie: 'cymbales'))->categorie);
    }
}
