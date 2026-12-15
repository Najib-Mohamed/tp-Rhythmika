<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lien « Administration » de l'en-tête du site : visible uniquement pour ROLE_ADMIN (desktop et menu mobile).
 */
final class LienAdministrationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerClient(): KernelBrowser
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    public function testUnAdministrateurVoitLeLienVersLeBackOffice(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $liens = $crawler->filter('header a[href="/admin"]');
        self::assertCount(2, $liens, 'Un lien desktop et un lien dans le menu mobile.');
        foreach ($liens->extract(['_text', 'data-turbo']) as [$texte, $turbo]) {
            self::assertStringContainsString('Administration', $texte);
            self::assertSame('false', $turbo, 'EasyAdmin doit être chargé sans Turbo.');
        }

        $client->click($liens->link());
        self::assertResponseIsSuccessful();
    }

    public function testUnClientNeVoitPasLeLien(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href="/admin"]'));
        self::assertSelectorTextNotContains('header', 'Administration');
    }

    public function testUnVisiteurNeVoitPasLeLien(): void
    {
        $client = $this->creerClient();

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href="/admin"]'));
    }
}
