<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\PriceFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceFormatterTest extends TestCase
{
    #[DataProvider('cases')]
    public function testFormat(int $cents, string $expected): void
    {
        self::assertSame($expected, (new PriceFormatter())->format($cents));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function cases(): iterable
    {
        yield 'zéro' => [0, "0,00\u{00A0}€"];
        yield 'centimes' => [5, "0,05\u{00A0}€"];
        yield 'simple' => [1999, "19,99\u{00A0}€"];
        yield 'milliers' => [129900, "1\u{202F}299,00\u{00A0}€"];
        yield 'millions' => [123456789, "1\u{202F}234\u{202F}567,89\u{00A0}€"];
        yield 'négatif' => [-250, "-2,50\u{00A0}€"];
    }
}
