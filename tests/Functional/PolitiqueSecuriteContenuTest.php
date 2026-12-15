<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Content Security Policy (nelmio_security) : en-tête, nonce sur les scripts, absence de JavaScript et de style inline.
 * Les autres en-têtes de sécurité sont posés par nginx, pas par Symfony.
 */
final class PolitiqueSecuriteContenuTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesPubliques(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'catalogue' => ['/produits'];
        yield 'connexion' => ['/connexion'];
    }

    private function entetePolitique(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client): string
    {
        $entete = $client->getResponse()->headers->get('Content-Security-Policy');
        self::assertNotNull($entete, 'L\'en-tête Content-Security-Policy est obligatoire.');

        return $entete;
    }

    #[DataProvider('pagesPubliques')]
    public function testLEnteteCspContientLesDirectivesDeBase(string $chemin): void
    {
        $client = static::createClient();

        $client->request('GET', $chemin);

        self::assertResponseIsSuccessful();
        $csp = $this->entetePolitique($client);
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
        self::assertStringContainsString("base-uri 'self'", $csp);
        self::assertStringContainsString("form-action 'self'", $csp);
        self::assertSame(1, preg_match("/script-src 'self'[^;]*'nonce-[A-Za-z0-9+\\/=_-]+'/", $csp), 'script-src doit porter un nonce : '.$csp);
    }

    #[DataProvider('pagesPubliques')]
    public function testLeNonceDeLEnteteEstCelDesScriptsDeLaPage(string $chemin): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', $chemin);

        self::assertSame(1, preg_match("/script-src[^;]*'nonce-([A-Za-z0-9+\\/=_-]+)'/", $this->entetePolitique($client), $correspondance));
        $nonce = $correspondance[1];
        $scripts = $crawler->filter('script');
        self::assertGreaterThan(0, $scripts->count(), 'La page doit contenir au moins le script de l\'importmap.');
        foreach ($scripts->extract(['nonce', 'type']) as [$nonceScript, $type]) {
            self::assertSame($nonce, $nonceScript, 'Chaque balise <script> doit porter le nonce de l\'en-tête (type '.$type.').');
        }
        self::assertGreaterThan(0, $crawler->filter('script[type="importmap"][nonce="'.$nonce.'"]')->count(), 'L\'importmap doit porter le nonce.');
    }

    public function testLeNonceChangeAChaqueRequete(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');
        preg_match("/'nonce-([^']+)'/", $this->entetePolitique($client), $premier);
        $client->request('GET', '/');
        preg_match("/'nonce-([^']+)'/", $this->entetePolitique($client), $second);

        self::assertNotEmpty($premier[1] ?? '');
        self::assertNotSame($premier[1], $second[1] ?? '', 'Le nonce doit être régénéré à chaque requête.');
    }

    #[DataProvider('pagesPubliques')]
    public function testAucunJavaScriptNiStyleInlineDansLesPages(string $chemin): void
    {
        $client = static::createClient();

        $client->request('GET', $chemin);

        $html = (string) $client->getResponse()->getContent();
        self::assertDoesNotMatchRegularExpression('/\son(click|submit|change|load|error|mouseover|focus)\s*=/i', $html, 'Aucun gestionnaire d\'événement inline (bloqué par la CSP).');
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html, 'Aucun attribut style inline.');
        self::assertDoesNotMatchRegularExpression('/href\s*=\s*["\']javascript:/i', $html, 'Aucun lien javascript:.');
    }

    /**
     * Non-régression : un `import '...css'` dans le JavaScript devient, dans l'importmap, un module
     * `data:application/javascript,` que la CSP (script-src sans data:) refuse. Tout le graphe de
     * modules `app` échoue alors silencieusement (plus de Stimulus, Live ni Turbo : boutons du panier inertes).
     * Chaque URL de l'importmap doit donc être compatible avec script-src.
     */
    #[DataProvider('pagesPubliques')]
    public function testLImportmapNeContientQueDesModulesAutorisesParLaCsp(string $chemin): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', $chemin);

        $importmap = $crawler->filter('script[type="importmap"]');
        self::assertCount(1, $importmap, 'La page doit contenir un importmap.');
        /** @var array{imports: array<string, string>} $carte */
        $carte = json_decode($importmap->text(), true, flags: \JSON_THROW_ON_ERROR);
        foreach ($carte['imports'] as $module => $url) {
            self::assertStringStartsWith('/', $url, \sprintf('Le module « %s » pointe vers « %s », refusé par script-src \'self\' (importer le CSS par <link>, pas depuis le JS).', $module, $url));
        }
    }

    #[DataProvider('pagesPubliques')]
    public function testSymfonyNEmetPasLesEntetesPosesParNginx(string $chemin): void
    {
        $client = static::createClient();

        $client->request('GET', $chemin);

        self::assertResponseNotHasHeader('X-Frame-Options', 'Posé par nginx, pas par Symfony.');
        self::assertResponseNotHasHeader('X-Content-Type-Options');
        self::assertResponseNotHasHeader('Referrer-Policy');
        self::assertResponseNotHasHeader('X-Content-Security-Policy', 'Les en-têtes CSP hérités sont désactivés (compat_headers: false).');
    }

    public function testLaPolitiqueNeAutoriseNiUnsafeInlineNiUnsafeEvalPourLesScripts(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');

        $csp = $this->entetePolitique($client);
        preg_match('/script-src[^;]*/', $csp, $script);
        self::assertStringNotContainsString('unsafe-inline', $script[0]);
        self::assertStringNotContainsString('unsafe-eval', $script[0]);
    }
}
