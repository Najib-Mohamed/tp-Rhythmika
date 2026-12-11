<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PanierTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testPanierVideRepond200(): void
    {
        $client = static::createClient();
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Votre panier est vide');
        self::assertSelectorExists('a[href="/produits"]');
    }

    public function testPanierAfficheLignesEtSousTotal(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        $cajon = ProductFactory::createOne(['category' => $categorie, 'name' => 'Cajon test', 'priceInCents' => 12_500, 'stock' => 10]);
        $bongos = ProductFactory::createOne(['category' => $categorie, 'name' => 'Bongos test', 'priceInCents' => 4_990, 'stock' => 10]);

        $this->remplirSession($client, [
            $cajon->getId()->toRfc4122() => 2,
            $bongos->getId()->toRfc4122() => 1,
        ]);
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.cart-row');
        // 2 x 125,00 + 49,90 = 299,90 (calculé en centimes).
        self::assertSelectorTextContains('.cart-subtotal', '299,90');
        self::assertSelectorExists('header [aria-label="Panier, 3 articles"]');
    }

    public function testEnTeteContientDeclencheurEtModaleDuPanier(): void
    {
        $client = static::createClient();
        $client->request('GET', '/produits');

        self::assertResponseIsSuccessful();
        // Desktop et mobile : lien /panier (repli sans JS) qui ouvre la modale.
        self::assertSelectorCount(2, 'header a[href="/panier"][aria-haspopup="dialog"][aria-controls="cart-modal"][aria-expanded="false"][data-action="cart-modal#open"]');
        self::assertSelectorExists('header dialog#cart-modal[data-cart-modal-target="dialog"]');
        self::assertSelectorExists('header dialog#cart-modal button[aria-label="Fermer le panier"]');
        self::assertSelectorExists('header[data-controller~="cart-modal"]');
    }

    public function testSurLaPageCartLeBoutonResteUnSimpleLien(): void
    {
        $client = static::createClient();
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('header a[href="/panier"][aria-haspopup="dialog"]');
        self::assertSelectorExists('header a[href="/panier"][aria-current="page"]');
    }

    public function testProduitsInvalidesSontRetiresDuPanier(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        $valide = ProductFactory::createOne(['category' => $categorie, 'stock' => 5]);
        $inactif = ProductFactory::createOne(['category' => $categorie, 'stock' => 5, 'isActive' => false]);
        $rupture = ProductFactory::createOne(['category' => $categorie, 'stock' => 0]);

        $this->remplirSession($client, [
            $valide->getId()->toRfc4122() => 50, // plafonné au stock (5)
            $inactif->getId()->toRfc4122() => 1,
            $rupture->getId()->toRfc4122() => 1,
            'pas-un-uuid' => 1,
        ]);
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.cart-row');
        self::assertSelectorExists('header [aria-label="Panier, 5 articles"]');
    }

    public function testPanierSurvitALaConnexion(): void
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => 'Djembe conserve', 'stock' => 5]);
        UserFactory::createOne(['email' => 'client@test.fr']);

        $this->remplirSession($client, [$produit->getId()->toRfc4122() => 2]);

        $crawler = $client->request('GET', '/connexion');
        $formulaire = $crawler->selectButton('Se connecter')->form(['_username' => 'client@test.fr', '_password' => 'password']);
        $client->submit($formulaire, [], ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseRedirects('/');

        $client->request('GET', '/panier');
        self::assertSelectorCount(1, '.cart-row');
        self::assertSelectorTextContains('.cart-row', 'Djembe conserve');
    }

    /**
     * @param array<string, int> $contenu
     */
    private function remplirSession(KernelBrowser $client, array $contenu): void
    {
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->set(CartService::SESSION_KEY, $contenu);
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }
}
