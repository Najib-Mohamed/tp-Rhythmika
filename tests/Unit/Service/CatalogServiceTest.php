<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Service\CatalogService;
use Doctrine\ORM\Tools\Pagination\Paginator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CatalogServiceTest extends TestCase
{
    #[DataProvider('cas')]
    public function testCountPages(int $total, int $attendu): void
    {
        $paginator = $this->createStub(Paginator::class);
        $paginator->method('count')->willReturn($total);
        $service = new CatalogService($this->createStub(ProductRepository::class), $this->createStub(CategoryRepository::class));

        self::assertSame($attendu, $service->countPages($paginator), "Total {$total} : nombre de pages inattendu.");
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function cas(): iterable
    {
        yield 'aucun résultat : au moins 1 page' => [0, 1];
        yield 'un produit' => [1, 1];
        yield 'exactement 12' => [12, 1];
        yield '13 produits' => [13, 2];
        yield '24 produits' => [24, 2];
        yield '25 produits' => [25, 3];
    }
}
