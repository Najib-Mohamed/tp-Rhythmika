<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class BackOfficeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerClient(): KernelBrowser
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::getContainer()->get('limiter.registration')->create('127.0.0.1')->reset();

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /** Client connecté en administrateur. */
    private function clientAdmin(?User $admin = null): KernelBrowser
    {
        $client = $this->creerClient();
        $client->loginUser($admin ?? UserFactory::new()->admin()->create());

        return $client;
    }

    /**
     * Relit une entité depuis la base (efface l'identity map).
     *
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function relire(string $classe, object $entite): object
    {
        $this->em()->clear();

        return $this->em()->find($classe, $entite->getId());
    }

    /**
     * @param list<string> $transitions
     */
    private function commande(array $transitions, string $reference = 'RHY-2026-000001', string $nomProduit = 'Djembé test'): Order
    {
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => $nomProduit, 'priceInCents' => 9_900, 'stock' => 10, 'imageFilename' => null]);
        $commande = OrderFactory::createOne(['reference' => $reference, 'lines' => [[$produit, 2]]]);
        foreach ($transitions as $transition) {
            static::getContainer()->get('state_machine.order_process')->apply($commande, $transition, 'pay' === $transition ? ['payment_reference' => 'FAKE-TEST-1'] : []);
        }
        $this->em()->flush();

        return $commande;
    }

    /** @return list<string> messages flash d'un type donné de la dernière requête. */
    private function flashes(KernelBrowser $client, string $type): array
    {
        /** @var FlashBagAwareSessionInterface $session */
        $session = $client->getRequest()->getSession();

        return $session->getFlashBag()->peek($type);
    }

    // --- Accès ---

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = $this->creerClient();

        $client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion', null, 'Un anonyme doit être redirigé vers la connexion.');
    }

    public function testUnClientSimpleReçoitUn403(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403, 'Un ROLE_USER ne doit pas accéder à /admin.');
    }

    public function testUnAdminAccedeAuTableauDeBord(): void
    {
        $client = $this->clientAdmin();

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful('Un admin doit accéder au tableau de bord.');
    }

    public function testUnClientSimpleReçoitUn403SurLesCrud(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        foreach (['category', 'product', 'order', 'user'] as $crud) {
            $client->request('GET', '/admin/'.$crud);
            self::assertResponseStatusCodeSame(403, "ROLE_USER interdit sur /admin/$crud.");
        }
    }

    // --- Fumée des CRUD ---

    public function testLesPagesIndexEtDetailRepondent200(): void
    {
        $client = $this->clientAdmin();
        $categorie = CategoryFactory::createOne();
        $produit = ProductFactory::createOne(['category' => $categorie, 'imageFilename' => null]);
        $commande = $this->commande(['checkout', 'pay']);
        $utilisateur = UserFactory::createOne();

        $pages = [
            '/admin/category', '/admin/category/'.$categorie->getId()->toRfc4122(),
            '/admin/product', '/admin/product/'.$produit->getId()->toRfc4122(),
            '/admin/order', '/admin/order/'.$commande->getId()->toRfc4122(),
            '/admin/user', '/admin/user/'.$utilisateur->getId()->toRfc4122(),
        ];
        foreach ($pages as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful("La page $url doit répondre 200.");
        }
    }

    public function testLeDetailDUneCommandeAfficheSesLignes(): void
    {
        $client = $this->clientAdmin();
        $commande = $this->commande(['checkout', 'pay']);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertSelectorTextContains('table', 'Djembé test', 'La ligne de commande doit être affichée.');
        self::assertSelectorTextContains('table', '198,00', 'Le total de ligne (2 x 99,00) doit être affiché.');
    }

    // --- Transitions de commande ---

    public function testLeBoutonExpedierEstPresentSurUneCommandePayeeEtAbsentSurUneCommandeEnAttente(): void
    {
        $client = $this->clientAdmin();
        $payee = $this->commande(['checkout', 'pay'], 'RHY-2026-000001');
        $enAttente = $this->commande(['checkout'], 'RHY-2026-000002', 'Cajon en attente');

        $crawler = $client->request('GET', '/admin/order/'.$payee->getId()->toRfc4122());
        self::assertGreaterThan(0, $crawler->filter('form[action$="/expedier"] input[name="_token"]')->count(), 'Le bouton Expédier doit être présent sur une commande payée.');

        $crawler = $client->request('GET', '/admin/order/'.$enAttente->getId()->toRfc4122());
        self::assertCount(0, $crawler->filter('form[action$="/expedier"]'), 'Pas de bouton Expédier sur une commande en attente.');
        self::assertGreaterThan(0, $crawler->filter('form[action$="/annuler"]')->count(), 'Annuler doit être proposé sur une commande en attente.');
    }

    public function testExpedierAvecUnJetonValideLaPasseEnExpedieeEtAjouteUnFlash(): void
    {
        $client = $this->clientAdmin();
        $commande = $this->commande(['checkout', 'pay']);
        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        $formulaire = $crawler->filter('form[action$="/expedier"]');

        $client->request('POST', $formulaire->attr('action'), ['_token' => $formulaire->filter('input[name="_token"]')->attr('value')]);

        self::assertResponseRedirects(null, null, 'Le POST doit rediriger vers le détail.');
        self::assertCount(1, $this->flashes($client, 'success'), 'Un flash de succès est attendu.');
        self::assertSame(OrderStatus::Shipped, $this->relire(Order::class, $commande)->getMarking(), 'La commande doit être expédiée.');
    }

    public function testExpedierAvecUnJetonInvalideNeChangeRien(): void
    {
        $client = $this->clientAdmin();
        $commande = $this->commande(['checkout', 'pay']);
        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        $action = $crawler->filter('form[action$="/expedier"]')->attr('action');

        $client->request('POST', $action, ['_token' => 'jeton-bidon']);

        self::assertResponseRedirects();
        self::assertCount(1, $this->flashes($client, 'danger'), 'Un flash d\'erreur est attendu.');
        self::assertSame(OrderStatus::Paid, $this->relire(Order::class, $commande)->getMarking(), 'Le statut doit rester payé.');
    }

    public function testExpedierSansJetonNeChangeRien(): void
    {
        $client = $this->clientAdmin();
        $commande = $this->commande(['checkout', 'pay']);
        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        $action = $crawler->filter('form[action$="/expedier"]')->attr('action');

        $client->request('POST', $action);

        self::assertSame(OrderStatus::Paid, $this->relire(Order::class, $commande)->getMarking());
    }

    public function testLeJetonDUneAutreTransitionEstRefuse(): void
    {
        $client = $this->clientAdmin();
        $commande = $this->commande(['checkout', 'pay']);
        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        $jetonRembourser = $crawler->filter('form[action$="/rembourser"] input[name="_token"]')->attr('value');
        $action = $crawler->filter('form[action$="/expedier"]')->attr('action');

        $client->request('POST', $action, ['_token' => $jetonRembourser]);

        self::assertSame(OrderStatus::Paid, $this->relire(Order::class, $commande)->getMarking(), 'Un jeton lié à une autre transition doit être refusé.');
    }

    public function testUnGetSurLaRouteDeTransitionEstRefuseEn405(): void
    {
        $client = $this->clientAdmin();
        $commande = $this->commande(['checkout', 'pay']);

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/expedier');

        self::assertResponseStatusCodeSame(405);
        self::assertSame(OrderStatus::Paid, $this->relire(Order::class, $commande)->getMarking());
    }

    public function testUnClientSimpleNePeutPasDeclencherUneTransition(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());
        $commande = $this->commande(['checkout', 'pay']);

        $client->request('POST', '/admin/order/'.$commande->getId()->toRfc4122().'/expedier', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::Paid, $this->relire(Order::class, $commande)->getMarking());
    }

    public function testExpedierUneCommandeDevenueImpossibleAfficheUnFlashDErreur(): void
    {
        $client = $this->clientAdmin();
        $commande = $this->commande(['checkout', 'pay']);
        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        $formulaire = $crawler->filter('form[action$="/expedier"]');
        $action = $formulaire->attr('action');
        $jeton = $formulaire->filter('input[name="_token"]')->attr('value');

        // La commande est remboursée entre l'affichage et le clic (double clic, autre administrateur).
        static::getContainer()->get('state_machine.order_process')->apply($this->em()->find(Order::class, $commande->getId()), 'refund');
        $this->em()->flush();
        $client->request('POST', $action, ['_token' => $jeton]);

        self::assertCount(1, $this->flashes($client, 'danger'), 'Le refus du workflow doit produire un flash d\'erreur.');
        self::assertSame(OrderStatus::Refunded, $this->relire(Order::class, $commande)->getMarking(), 'Le statut ne doit pas changer.');
    }

    /** Jeton du formulaire caché de suppression d'EasyAdmin, lu sur la page d'index. */
    private function jetonSuppression(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/admin/category');

        return $crawler->filter('#action-confirmation-form input[name="token"]')->attr('value');
    }

    // --- Catégories ---

    public function testLaSuppressionDUneCategorieAvecProduitsEstRefusee(): void
    {
        $client = $this->clientAdmin();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie, 'imageFilename' => null]);
        $id = $categorie->getId();

        $jeton = $this->jetonSuppression($client);
        $client->request('POST', '/admin/category/'.$id->toRfc4122().'/delete', ['token' => $jeton]);

        self::assertResponseRedirects();
        self::assertNotNull($this->em()->find(Category::class, $id), 'La catégorie avec produits doit rester en base.');
        self::assertCount(1, $this->flashes($client, 'danger'), 'Un flash d\'erreur est attendu.');
    }

    public function testUneCategorieVideEstSupprimable(): void
    {
        $client = $this->clientAdmin();
        $categorie = CategoryFactory::createOne();
        $id = $categorie->getId();

        $jeton = $this->jetonSuppression($client);
        $client->request('POST', '/admin/category/'.$id->toRfc4122().'/delete', ['token' => $jeton]);

        self::assertResponseRedirects();
        $this->em()->clear();
        self::assertNull($this->em()->find(Category::class, $id), 'Une catégorie vide doit pouvoir être supprimée.');
    }

    // --- Utilisateurs ---

    public function testUnAdminQuiRetireSonPropreRoleAdminLeConserve(): void
    {
        $client = $this->creerClient();
        $admin = UserFactory::new()->admin()->create();
        $client->loginUser($admin);

        $crawler = $client->request('GET', '/admin/user/'.$admin->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form[name="User"]')->form();
        /** @var ChoiceFormField $roles */
        $roles = $formulaire['User[roles]'];
        $roles->select([]);
        $client->submit($formulaire);

        self::assertContains('ROLE_ADMIN', $this->relire(User::class, $admin)->getRoles(), 'L\'admin doit conserver son rôle.');
        self::assertCount(1, $this->flashes($client, 'warning'), 'Un avertissement est attendu.');
    }

    public function testUnAdminPeutRetrograderUnAutreAdmin(): void
    {
        $client = $this->clientAdmin();
        $autre = UserFactory::new()->admin()->create();

        $crawler = $client->request('GET', '/admin/user/'.$autre->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form[name="User"]')->form();
        /** @var ChoiceFormField $roles */
        $roles = $formulaire['User[roles]'];
        $roles->select([]);
        $client->submit($formulaire);

        self::assertNotContains('ROLE_ADMIN', $this->relire(User::class, $autre)->getRoles(), 'L\'autre admin doit être rétrogradé.');
    }

    // --- Stock produit ---

    public function testLEditionDuStockEnregistreUneValeurValide(): void
    {
        $client = $this->clientAdmin();
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'stock' => 5, 'imageFilename' => null]);

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[stock]'] = '42';
        $client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame(42, $this->relire(Product::class, $produit)->getStock(), 'Le stock doit valoir 42.');
    }

    public function testLEditionDuStockRefuseUneValeurNegativeSansErreur500(): void
    {
        $client = $this->clientAdmin();
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'stock' => 5, 'imageFilename' => null]);

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[stock]'] = '-3';
        $client->submit($formulaire);

        self::assertResponseStatusCodeSame(422, 'Le formulaire invalide doit être réaffiché (pas de 500).');
        self::assertSelectorTextContains('body', 'Le stock ne peut pas être négatif.');
        self::assertSame(5, $this->relire(Product::class, $produit)->getStock(), 'Le stock ne doit pas changer.');
    }
}
