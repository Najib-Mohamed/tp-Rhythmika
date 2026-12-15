<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CommandeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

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

    private function produit(string $nom = 'Cajon test', int $prix = 12_500): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => $nom, 'priceInCents' => $prix, 'stock' => 10, 'imageFilename' => null]);
    }

    private function nombreDeCommandes(): int
    {
        return (int) static::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    /**
     * Connecte un client dont le panier contient les produits donnés ; renvoie le jeton CSRF lu dans le formulaire du panier.
     *
     * @param array<string, int> $contenu
     */
    private function connecterAvecPanier(KernelBrowser $client, User $utilisateur, array $contenu): string
    {
        if ([] !== $contenu) {
            $this->remplirSession($client, $contenu);
        }
        $client->loginUser($utilisateur);
        $crawler = $client->request('GET', '/panier');
        self::assertResponseIsSuccessful();

        return $crawler->filter('form[action="/commande"] input[name="_csrf_token"]')->attr('value');
    }

    public function testCommandeAnonymeRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();

        $client->request('POST', '/commande');

        self::assertResponseRedirects('/connexion');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    /**
     * Retire le panier de la session du client (le formulaire « Commander » n'existe pas pour un panier vide :
     * le jeton est donc lu avant le vidage).
     */
    private function viderLePanierDeLaSession(KernelBrowser $client): void
    {
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->setId($client->getCookieJar()->get($session->getName())->getValue());
        $session->start();
        $session->remove(CartService::SESSION_KEY);
        $session->save();
    }

    public function testCommandeSansJetonCsrfEstRefusee(): void
    {
        $client = static::createClient();
        $produit = $this->produit();
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);

        $client->request('POST', '/commande');

        self::assertResponseRedirects('/panier', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--warning', 'Votre session a expiré');
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande sans jeton.');
    }

    public function testCommandeAvecJetonInvalideEstRefusee(): void
    {
        $client = static::createClient();
        $produit = $this->produit();
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);

        $client->request('POST', '/commande', ['_csrf_token' => 'jeton-invalide']);

        self::assertResponseRedirects('/panier', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--warning', 'Votre session a expiré');
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande avec un jeton invalide.');
    }

    public function testCommandeValideRedirigeVersLeRecapitulatif(): void
    {
        $client = static::createClient();
        $cajon = $this->produit('Cajon test', 12_500);
        $bongos = $this->produit('Bongos test', 4_990);
        $jeton = $this->connecterAvecPanier($client, UserFactory::createOne(), [
            $cajon->getId()->toRfc4122() => 2,
            $bongos->getId()->toRfc4122() => 1,
        ]);

        $client->request('POST', '/commande', ['_csrf_token' => $jeton]);

        $commande = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($commande, 'Une commande doit être créée.');
        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122(), 303);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Récapitulatif de commande');
        self::assertSelectorTextContains('body', (string) $commande->getReference());
        self::assertSelectorTextContains('body', 'Cajon test');
        self::assertSelectorTextContains('body', 'Bongos test');
        self::assertSelectorTextContains('body', 'Quantité : 2');
        // 2 x 125,00 + 49,90 = 299,90 (calculé en centimes).
        self::assertSelectorTextContains('body', '299,90');
    }

    public function testCommandeAvecPanierVideRedirigeVersLePanierAvecUnFlash(): void
    {
        $client = static::createClient();
        $produit = $this->produit();
        $jeton = $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);
        $this->viderLePanierDeLaSession($client);

        $client->request('POST', '/commande', ['_csrf_token' => $jeton]);

        self::assertResponseRedirects('/panier', 303);
        /** @var FlashBagAwareSessionInterface $session */
        $session = $client->getRequest()->getSession();
        $flashs = $session->getFlashBag()->peekAll();
        self::assertArrayHasKey('warning', $flashs);
        self::assertSame(['Votre panier est vide.'], $flashs['warning']);
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUnAutreUtilisateurNePeutPasVoirLaCommande(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
    }

    public function testLeProprietaireEtUnAdminPeuventVoirLaCommande(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::createOne(['customer' => $proprietaire, 'reference' => 'RHY-2026-000001', 'lines' => [[$this->produit(), 1]]]);

        $client->loginUser($proprietaire);
        $client->request('GET', '/commande/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();

        $client->loginUser(UserFactory::new()->admin()->create());
        $client->request('GET', '/commande/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
    }

    public function testUuidInconnuOuInvalideDonne404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande/01990000-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/commande/42');
        self::assertResponseStatusCodeSame(404);
    }

    public function testLeRecapitulatifSAfficheSansLeProduitDOrigine(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $produit = $this->produit('Produit supprimé', 8_000);
        $commande = OrderFactory::createOne(['customer' => $proprietaire, 'reference' => 'RHY-2026-000007', 'lines' => [[$produit, 3]]]);
        $id = $commande->getId()->toRfc4122();

        // Suppression du produit : la clé étrangère passe à NULL (ON DELETE SET NULL).
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
        $em->clear();
        self::assertNull($em->find(Order::class, $commande->getId())->getItems()->first()->getProduct());

        $client->loginUser($proprietaire);
        $client->request('GET', '/commande/'.$id);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Produit supprimé');
        self::assertSelectorTextContains('body', '240,00');
    }

    public function testLePanierAfficheLeFormulaireCommanderPourUnUtilisateurConnecte(): void
    {
        $client = static::createClient();
        $produit = $this->produit();
        $this->remplirSession($client, [$produit->getId()->toRfc4122() => 1]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/commande"][method="post"]');
        self::assertCount(1, $crawler->filter('form[action="/commande"] input[name="_csrf_token"]'), 'Le formulaire doit porter un jeton CSRF.');
        self::assertSelectorTextContains('form[action="/commande"] button', 'Commander');
    }
}
