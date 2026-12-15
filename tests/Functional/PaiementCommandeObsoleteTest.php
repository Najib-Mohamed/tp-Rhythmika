<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Paiement d'une commande devenue obsolète (produit désactivé, prix modifié) et limiteur de débit du paiement.
 */
final class PaiementCommandeObsoleteTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerClient(): KernelBrowser
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function produit(string $nom = 'Cajon test', int $prix = 12_500, int $stock = 10): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'imageFilename' => null]);
    }

    /**
     * @param list<array{Product, int}> $lignes
     */
    private function commandeEnAttente(User $client, array $lignes, string $reference = 'RHY-2026-000001'): Order
    {
        $commande = OrderFactory::createOne(['customer' => $client, 'reference' => $reference, 'lines' => $lignes]);
        static::getContainer()->get('state_machine.order_process')->apply($commande, 'checkout');
        $this->em()->flush();

        return $commande;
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

    private function jeton(KernelBrowser $client, Order $commande, string $scenario): string
    {
        $crawler = $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();

        return $crawler->filter(\sprintf('form[action$="/%s"] input[name="_csrf_token"]', $scenario))->attr('value');
    }

    private function payer(KernelBrowser $client, Order $commande, string $scenario, string $jeton): void
    {
        $client->request('POST', \sprintf('/paiement/%s/%s', $commande->getId()->toRfc4122(), $scenario), ['_csrf_token' => $jeton]);
    }

    private function statut(Order $commande): OrderStatus
    {
        $this->em()->clear();

        return $this->em()->find(Order::class, $commande->getId())->getStatus();
    }

    private function sql(string $requete, Product $produit): void
    {
        $this->em()->getConnection()->executeStatement($requete, ['id' => $produit->getId()->toBinary()]);
    }

    // --- Produit désactivé ---

    public function testUnProduitDesactiveRenvoieAuPanierAvecUnMessage(): void
    {
        $client = $this->creerClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit('Cajon désactivé');
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 1]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');
        $this->sql('UPDATE product SET is_active = 0 WHERE id = :id', $cajon);

        $client->enableProfiler();
        $this->payer($client, $commande, 'succes', $jeton);

        self::assertResponseRedirects('/panier', 303, 'Une commande obsolète renvoie vers le panier.');
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'n\'est plus disponible à la vente');
        self::assertSelectorTextContains('.flash--error', 'Cajon désactivé');
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande), 'La commande reste en attente de paiement.');
    }

    public function testUnProduitDesactiveNeDecrementePasLeStock(): void
    {
        $client = $this->creerClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit('Cajon', 12_500, 10);
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 2]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');
        $this->sql('UPDATE product SET is_active = 0 WHERE id = :id', $cajon);

        $this->payer($client, $commande, 'succes', $jeton);

        self::assertSame(10, (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $cajon->getId()->toBinary()]));
    }

    // --- Prix modifié ---

    public function testUnPrixModifieRenvoieAuPanierAvecUnMessage(): void
    {
        $client = $this->creerClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit('Cajon augmenté', 12_500);
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 1]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');
        $this->sql('UPDATE product SET price_in_cents = 13000 WHERE id = :id', $cajon);

        $client->enableProfiler();
        $this->payer($client, $commande, 'succes', $jeton);

        self::assertResponseRedirects('/panier', 303);
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Le prix de « Cajon augmenté » a changé');
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testApresUnChangementDePrixLeClientRepasseParLeCheckoutEtPayeAuNouveauPrix(): void
    {
        $client = $this->creerClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit('Cajon', 12_500, 10);
        $this->remplirSession($client, [$cajon->getId()->toRfc4122() => 2]);
        $client->loginUser($proprietaire);

        // 1. Première commande au prix initial, créée par le checkout.
        $crawler = $client->request('GET', '/panier');
        $client->request('POST', '/commande', ['_csrf_token' => $crawler->filter('form[action="/commande"] input[name="_csrf_token"]')->attr('value')]);
        self::assertResponseRedirects();
        $ancienneId = basename((string) $client->getResponse()->headers->get('Location'));
        $ancienne = $this->em()->find(Order::class, $ancienneId);
        self::assertSame(25_000, $ancienne->getTotalInCents());
        $jeton = $this->jeton($client, $ancienne, 'succes');

        // 2. Le prix change : le paiement est refusé et renvoie au panier.
        $this->sql('UPDATE product SET price_in_cents = 13000 WHERE id = :id', $cajon);
        $this->payer($client, $ancienne, 'succes', $jeton);
        self::assertResponseRedirects('/panier', 303);

        // 3. Retour par le checkout : nouvelle commande au nouveau prix, l'ancienne est annulée.
        $crawler = $client->followRedirect();
        $client->request('POST', '/commande', ['_csrf_token' => $crawler->filter('form[action="/commande"] input[name="_csrf_token"]')->attr('value')]);
        self::assertResponseRedirects();
        $nouvelleId = basename((string) $client->getResponse()->headers->get('Location'));
        self::assertNotSame($ancienneId, $nouvelleId, 'Une nouvelle commande doit être créée.');

        $this->em()->clear();
        $nouvelle = $this->em()->find(Order::class, $nouvelleId);
        self::assertSame(OrderStatus::PendingPayment, $nouvelle->getStatus());
        self::assertSame(26_000, $nouvelle->getTotalInCents(), '2 x 130,00 € au nouveau prix.');
        self::assertSame(13_000, $nouvelle->getItems()->first()->getUnitPriceInCents());
        $anciennePersistee = $this->em()->find(Order::class, $ancienneId);
        self::assertSame(OrderStatus::Cancelled, $anciennePersistee->getStatus(), 'L\'ancienne commande doit être annulée.');
        self::assertSame(25_000, $anciennePersistee->getTotalInCents(), 'L\'ancienne commande garde son prix figé.');

        // 4. Le paiement de la nouvelle commande réussit.
        $jeton = $this->jeton($client, $nouvelle, 'succes');
        $this->payer($client, $nouvelle, 'succes', $jeton);
        self::assertResponseRedirects('/commande/'.$nouvelleId.'/confirmation', 303);
        self::assertSame(OrderStatus::Paid, $this->statut($nouvelle));
    }

    // --- Limiteur de débit ---

    public function testLaOnziemeSoumissionEnUneMinuteEstLimitee(): void
    {
        $client = $this->creerClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'echec');
        $lien = '/commande/'.$commande->getId()->toRfc4122();

        for ($i = 1; $i <= 10; ++$i) {
            $this->payer($client, $commande, 'echec', $jeton);
            self::assertResponseRedirects($lien, 303, \sprintf('Soumission %d : encore acceptée.', $i));
        }

        $this->payer($client, $commande, 'echec', $jeton);
        self::assertResponseRedirects('/paiement/'.$commande->getId()->toRfc4122(), 303, 'La 11e soumission doit être refusée.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--warning', 'Trop de tentatives de paiement');
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testLAffichageDeLaPasserelleNEstPasCompteDansLeLimiteur(): void
    {
        $client = $this->creerClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'echec');

        for ($i = 0; $i < 12; ++$i) {
            $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
            self::assertResponseIsSuccessful('Les GET ne sont pas limités.');
        }

        $this->payer($client, $commande, 'echec', $jeton);
        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122(), 303, 'La première soumission passe après 12 affichages.');
    }

    public function testLesQuotasSontDistinctsParUtilisateur(): void
    {
        $client = $this->creerClient();
        $alice = UserFactory::createOne(['email' => 'alice@test.fr']);
        $bob = UserFactory::createOne(['email' => 'bob@test.fr']);
        $commandeAlice = $this->commandeEnAttente($alice, [[$this->produit('A', 1_000), 1]], 'RHY-2026-000001');
        $commandeBob = $this->commandeEnAttente($bob, [[$this->produit('B', 2_000), 1]], 'RHY-2026-000002');

        $client->loginUser($alice);
        $jetonAlice = $this->jeton($client, $commandeAlice, 'echec');
        for ($i = 0; $i < 11; ++$i) {
            $this->payer($client, $commandeAlice, 'echec', $jetonAlice);
        }
        self::assertResponseRedirects('/paiement/'.$commandeAlice->getId()->toRfc4122(), 303, 'Alice a épuisé son quota.');

        $client->loginUser($bob);
        $jetonBob = $this->jeton($client, $commandeBob, 'echec');
        $this->payer($client, $commandeBob, 'echec', $jetonBob);
        self::assertResponseRedirects('/commande/'.$commandeBob->getId()->toRfc4122(), 303, 'Bob n\'est pas affecté par le quota d\'Alice.');
    }
}
