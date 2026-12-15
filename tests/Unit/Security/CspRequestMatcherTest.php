<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\CspRequestMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CspRequestMatcherTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function cheminsExclus(): iterable
    {
        yield 'barre de debug' => ['/_wdt/abc123'];
        yield 'profiler' => ['/_profiler/abc123'];
        yield 'racine du profiler' => ['/_profiler'];
        yield 'racine de la barre de debug' => ['/_wdt'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cheminsProteges(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'catalogue' => ['/produits'];
        yield 'connexion' => ['/connexion'];
        yield 'admin' => ['/admin'];
        yield 'préfixe trompeur' => ['/_wdtx'];
        yield 'profiler dans un sous-chemin' => ['/produit/_profiler'];
    }

    #[DataProvider('cheminsExclus')]
    public function testLeProfilerEtLaBarreDeDebugSontExclus(string $chemin): void
    {
        self::assertFalse(new CspRequestMatcher()->matches(Request::create($chemin)), \sprintf('La CSP ne doit pas s\'appliquer à %s.', $chemin));
    }

    #[DataProvider('cheminsProteges')]
    public function testLesAutresCheminsSontProteges(string $chemin): void
    {
        self::assertTrue(new CspRequestMatcher()->matches(Request::create($chemin)), \sprintf('La CSP doit s\'appliquer à %s.', $chemin));
    }
}
