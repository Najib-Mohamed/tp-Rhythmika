<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class CategoryTest extends TestCase
{
    public function testLIdentifiantEstUnUuidV7DesLaConstruction(): void
    {
        $categorie = new Category('Cymbales', 'cymbales');

        self::assertInstanceOf(UuidV7::class, $categorie->getId());
        self::assertSame('Cymbales', (string) $categorie);
    }
}
