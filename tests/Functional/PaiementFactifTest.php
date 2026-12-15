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

final class PaiementFactifTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function produit(string $nom = 'Cajon test', int $prix = 12_500, int $stock = 10): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'imageFilename' => null]);
    }

    /**
     * Commande « pending_payment » obtenue uniquement via le workflow.
     *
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

    /**
     * Lit le jeton CSRF du formulaire de la page de paiement pour un scénario donné.
     */
    private function jeton(KernelBrowser $client, Order $commande, string $scenario): string
    {
        $crawler = $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();

        return $crawler->filter(\sprintf('form[action$="/%s"] input[name="_csrf_token"]', $scenario))->attr('value');
    }

    private function soumettre(KernelBrowser $client, Order $commande, string $scenario, ?string $jeton): void
    {
        $client->request('POST', \sprintf('/paiement/%s/%s', $commande->getId()->toRfc4122(), $scenario), null === $jeton ? [] : ['_csrf_token' => $jeton]);
    }

    private function statut(Order $commande): OrderStatus
    {
        $this->em()->clear();

        return $this->em()->find(Order::class, $commande->getId())->getStatus();
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    /**
     * @return list<string>
     */
    private function panierEnSession(KernelBrowser $client): array
    {
        return array_keys($client->getRequest()->getSession()->get(CartService::SESSION_KEY, []));
    }

    public function testLaPageDePaiementAfficheLesTroisScenarios(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser($proprietaire);

        $crawler = $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        foreach (['succes', 'echec', 'abandon'] as $scenario) {
            self::assertCount(1, $crawler->filter(\sprintf('form[method="post"][action$="/%s"] input[name="_csrf_token"]', $scenario)), \sprintf('Le scénario « %s » doit avoir son formulaire et son jeton CSRF.', $scenario));
        }
    }

    public function testLaPageDePaiementIndiqueQueLaBoutiqueEstUneDemonstration(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser($proprietaire);

        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());

        self::assertSelectorTextContains('[role="note"]', 'Boutique de démonstration : aucun paiement réel');
    }

    public function testSimulerSuccesPayeLaCommande(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne(['email' => 'camille@test.fr']);
        $cajon = $this->produit('Cajon test', 12_500, 10);
        $bongos = $this->produit('Bongos test', 4_990, 4);
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 2], [$bongos, 1]], 'RHY-2026-000123');
        $this->remplirSession($client, [$cajon->getId()->toRfc4122() => 2, $bongos->getId()->toRfc4122() => 1]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');

        $client->enableProfiler();
        $this->soumettre($client, $commande, 'succes', $jeton);

        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122().'/confirmation', 303);
        self::assertSame([], $this->panierEnSession($client), 'Le panier doit être vidé.');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'camille@test.fr');
        self::assertEmailSubjectContains($email, 'RHY-2026-000123');
        self::assertEmailTextBodyContains($email, 'RHY-2026-000123');

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Paid, $relue->getStatus());
        self::assertNotNull($relue->getPaidAt());
        self::assertStringStartsWith('FAKE-', (string) $relue->getPaymentReference());
        self::assertSame(8, $this->stock($cajon));
        self::assertSame(3, $this->stock($bongos));

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'RHY-2026-000123');
        // 2 x 125,00 + 49,90 = 299,90 (centimes).
        self::assertSelectorTextContains('body', '299,90');
    }

    public function testSimulerEchecLaisseLaCommandeEnAttente(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit();
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 2]]);
        $this->remplirSession($client, [$cajon->getId()->toRfc4122() => 2]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'echec');

        $client->enableProfiler();
        $this->soumettre($client, $commande, 'echec', $jeton);

        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122(), 303);
        self::assertEmailCount(0);
        self::assertSame([$cajon->getId()->toRfc4122()], $this->panierEnSession($client), 'Le panier est conservé.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'fonds insuffisants');
        self::assertSelectorTextContains('body', 'Payer');
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
        self::assertSame(10, $this->stock($cajon));
    }

    public function testSimulerAbandonAnnuleLaCommandeEtConserveLePanier(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit();
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 1]]);
        $this->remplirSession($client, [$cajon->getId()->toRfc4122() => 1]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'abandon');

        $client->enableProfiler();
        $this->soumettre($client, $commande, 'abandon', $jeton);

        self::assertResponseRedirects('/panier', 303);
        self::assertEmailCount(0);
        self::assertSame([$cajon->getId()->toRfc4122()], $this->panierEnSession($client));
        self::assertSame(OrderStatus::Cancelled, $this->statut($commande));
        self::assertSame(10, $this->stock($cajon));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--warning', 'abandonné');
        self::assertSelectorTextContains('body', 'Cajon test');
    }

    public function testJetonCsrfAbsentOuInvalideNeDeclencheAucuneTransition(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit();
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 1]]);
        $client->loginUser($proprietaire);
        $jetonEchec = $this->jeton($client, $commande, 'echec');

        foreach (['succes', 'abandon'] as $scenario) {
            foreach ([null, 'jeton-invalide', $jetonEchec] as $jeton) {
                $client->enableProfiler();
                $this->soumettre($client, $commande, $scenario, $jeton);

                self::assertResponseRedirects('/paiement/'.$commande->getId()->toRfc4122(), 303, \sprintf('Scénario %s : retour à la passerelle.', $scenario));
                self::assertEmailCount(0);
                self::assertSame(OrderStatus::PendingPayment, $this->statut($commande), \sprintf('Scénario %s : aucune transition sans jeton valide.', $scenario));
                self::assertSame(10, $this->stock($cajon));
            }
        }
        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertSelectorTextContains('.flash--warning', 'Votre session a expiré');
    }

    public function testUnAutreClientReçoit403SurLaPasserelle(): void
    {
        $client = static::createClient();
        $commande = $this->commandeEnAttente(UserFactory::createOne(), [[$this->produit(), 1]]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/paiement/'.$commande->getId()->toRfc4122().'/succes', ['_csrf_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testUnAdminNePeutPasPayerLaCommandeDUnClient(): void
    {
        $client = static::createClient();
        $commande = $this->commandeEnAttente(UserFactory::createOne(), [[$this->produit(), 1]]);
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/paiement/'.$commande->getId()->toRfc4122().'/succes');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $commande = $this->commandeEnAttente(UserFactory::createOne(), [[$this->produit(), 1]]);

        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseRedirects('/connexion');

        $client->request('POST', '/paiement/'.$commande->getId()->toRfc4122().'/succes');
        self::assertResponseRedirects('/connexion');
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testUnScenarioInconnuDonne404(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser($proprietaire);

        $client->request('POST', '/paiement/'.$commande->getId()->toRfc4122().'/rembourse');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testUneCommandeDejaPayeeRedirigeSansDoublePaiement(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit();
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 2]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');
        $this->soumettre($client, $commande, 'succes', $jeton);
        self::assertResponseRedirects();
        $this->em()->clear();
        $referenceInitiale = $this->em()->find(Order::class, $commande->getId())->getPaymentReference();

        $lien = '/commande/'.$commande->getId()->toRfc4122();
        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseRedirects($lien, 303);

        // Rejeu du même formulaire (jeton encore valide) : refusé.
        $client->enableProfiler();
        $this->soumettre($client, $commande, 'succes', $jeton);
        self::assertResponseRedirects($lien, 303);
        self::assertEmailCount(0);

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertSame(OrderStatus::Paid, $relue->getStatus());
        self::assertSame($referenceInitiale, $relue->getPaymentReference());
        self::assertSame(8, $this->stock($cajon), 'Le stock ne doit être décrémenté qu\'une fois.');
    }

    public function testUneCommandeAnnuleeRedirigeVersLeRecapitulatif(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit();
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 1]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');
        static::getContainer()->get('state_machine.order_process')->apply($this->em()->find(Order::class, $commande->getId()), 'cancel');
        $this->em()->flush();

        $lien = '/commande/'.$commande->getId()->toRfc4122();
        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseRedirects($lien, 303);

        $client->enableProfiler();
        $this->soumettre($client, $commande, 'succes', $jeton);
        self::assertResponseRedirects($lien, 303);
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Cancelled, $this->statut($commande));
        self::assertSame(10, $this->stock($cajon));
    }

    public function testUnStockInsuffisantBloqueLePaiementAvecUnMessage(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit('Cajon test', 12_500, 5);
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 3]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 1 WHERE id = :id', ['id' => $cajon->getId()->toBinary()]);

        $client->enableProfiler();
        $this->soumettre($client, $commande, 'succes', $jeton);

        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122(), 303);
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Stock insuffisant');
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
        self::assertSame(1, $this->stock($cajon), 'Le stock ne doit pas changer.');
    }

    public function testUnProduitSupprimeBloqueLePaiement(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $cajon = $this->produit('Cajon supprimé');
        $commande = $this->commandeEnAttente($proprietaire, [[$cajon, 1]]);
        $client->loginUser($proprietaire);
        $jeton = $this->jeton($client, $commande, 'succes');
        $this->em()->getConnection()->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $cajon->getId()->toBinary()]);

        $client->enableProfiler();
        $this->soumettre($client, $commande, 'succes', $jeton);

        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122(), 303);
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'n\'est plus disponible');
        self::assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testLaConfirmationRedirigeSiLaCommandeNEstPasPayee(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser($proprietaire);

        $client->request('GET', '/commande/'.$commande->getId()->toRfc4122().'/confirmation');

        self::assertResponseRedirects('/commande/'.$commande->getId()->toRfc4122(), 303);
    }

    public function testLaConfirmationEstInterditeAUnAutreClient(): void
    {
        $client = static::createClient();
        $commande = $this->commandeEnAttente(UserFactory::createOne(), [[$this->produit(), 1]]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande/'.$commande->getId()->toRfc4122().'/confirmation');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLeBoutonPayerNEstPresentQueSurUneCommandeEnAttente(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser($proprietaire);
        $lien = '/commande/'.$commande->getId()->toRfc4122();

        $crawler = $client->request('GET', $lien);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/paiement/'.$commande->getId()->toRfc4122().'"]'), 'Le bouton « Payer » doit pointer vers la passerelle.');
        self::assertSelectorTextContains('body', 'Payer');

        static::getContainer()->get('state_machine.order_process')->apply($this->em()->find(Order::class, $commande->getId()), 'cancel');
        $this->em()->flush();

        $crawler = $client->request('GET', $lien);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href^="/paiement/"]'), 'Aucun bouton « Payer » sur une commande annulée.');
    }

    public function testMesCommandesListeLesCommandesDuClientHorsPanier(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $this->commandeEnAttente($moi, [[$this->produit('A', 1_000), 1]], 'RHY-2026-000001');
        $this->commandeEnAttente($autre, [[$this->produit('B', 2_000), 1]], 'RHY-2026-000002');
        // Commande encore au statut « panier » : jamais listée.
        OrderFactory::createOne(['customer' => $moi, 'lines' => [[$this->produit('C', 3_000), 1]]]);
        $client->loginUser($moi);

        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Mes commandes');
        self::assertSelectorTextContains('body', 'RHY-2026-000001');
        self::assertSelectorTextNotContains('body', 'RHY-2026-000002');
        self::assertCount(1, $client->getCrawler()->filter('a[href^="/commande/"]'), 'Une seule commande (hors panier, hors autres clients).');
    }

    public function testMesCommandesEstVideSansCommande(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/compte');

        self::assertSelectorTextContains('body', 'Vous n\'avez pas encore passé de commande.');
    }
}
