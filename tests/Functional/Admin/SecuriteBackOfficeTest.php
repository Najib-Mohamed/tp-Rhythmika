<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Correctifs de sécurité du back-office : verrou optimiste des produits, saisie des prix, échappement des flashes,
 * confirmation sans JavaScript inline, journal d'audit des changements de rôle.
 */
final class SecuriteBackOfficeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const MESSAGE_CONFLIT = 'Le produit a été modifié entre-temps, rechargez la page.';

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

    private function clientAdmin(?User $admin = null): KernelBrowser
    {
        $client = $this->creerClient();
        $client->loginUser($admin ?? UserFactory::new()->admin()->create());

        return $client;
    }

    /**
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

    private function produit(int $stock = 5, int $prix = 9_900): Product
    {
        return ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'stock' => $stock, 'priceInCents' => $prix, 'imageFilename' => null]);
    }

    private function formulaireProduit(KernelBrowser $client, Product $produit): Form
    {
        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        self::assertResponseIsSuccessful();

        return $crawler->filter('form[name="Product"]')->form();
    }

    /** @return list<string> */
    private function flashes(KernelBrowser $client, string $type): array
    {
        /** @var FlashBagAwareSessionInterface $session */
        $session = $client->getRequest()->getSession();

        return $session->getFlashBag()->peek($type);
    }

    // --- Verrou optimiste des produits ---

    public function testLeFormulaireProduitEmbarqueLaVersionCourante(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit();

        $formulaire = $this->formulaireProduit($client, $produit);

        self::assertTrue($formulaire->has('Product[versionSoumise]'), 'Le champ caché de version doit être présent.');
        self::assertSame((string) $produit->getVersion(), $formulaire['Product[versionSoumise]']->getValue());
    }

    public function testUnEnvoiNominalEnregistreEtIncrementeLaVersion(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5);
        $formulaire = $this->formulaireProduit($client, $produit);
        $formulaire['Product[stock]'] = '42';

        $client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertCount(0, $this->flashes($client, 'danger'), 'Aucun conflit attendu.');
        $relu = $this->relire(Product::class, $produit);
        self::assertSame(42, $relu->getStock());
        self::assertSame(2, $relu->getVersion(), 'La mise à jour incrémente la version.');
    }

    public function testUneVersionObsoleteEstRefuseeAvecUnFlashSansErreur500(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5);
        $formulaire = $this->formulaireProduit($client, $produit);
        // Un paiement ou un autre administrateur modifie le produit pendant que le formulaire est ouvert.
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = 3, version = version + 1 WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
        $formulaire['Product[stock]'] = '99';

        $client->submit($formulaire);

        self::assertResponseRedirects(null, 303, 'Un conflit doit rediriger (303), pas produire une erreur 500.');
        self::assertSame([self::MESSAGE_CONFLIT], $this->flashes($client, 'danger'));
        self::assertSame(3, $this->relire(Product::class, $produit)->getStock(), 'Le produit ne doit pas être écrasé.');
    }

    public function testLeFlashDeConflitEstAfficheApresLaRedirection(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5);
        $formulaire = $this->formulaireProduit($client, $produit);
        $this->em()->getConnection()->executeStatement('UPDATE product SET version = version + 1 WHERE id = :id', ['id' => $produit->getId()->toBinary()]);

        $client->submit($formulaire);
        $client->followRedirect();

        self::assertResponseIsSuccessful('La page d\'édition rechargée doit s\'afficher.');
        self::assertSelectorTextContains('body', 'modifié entre-temps');
    }

    public function testUneVersionFalsifieeVersLeBasEstRefusee(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5);
        $this->em()->getConnection()->executeStatement('UPDATE product SET version = 7 WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
        $formulaire = $this->formulaireProduit($client, $produit);
        $formulaire['Product[versionSoumise]'] = '1';
        $formulaire['Product[stock]'] = '99';

        $client->submit($formulaire);

        self::assertResponseRedirects(null, 303);
        self::assertSame([self::MESSAGE_CONFLIT], $this->flashes($client, 'danger'));
        self::assertSame(5, $this->relire(Product::class, $produit)->getStock());
    }

    public function testUneVersionAbsenteEstTraiteeCommeUnConflit(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5);
        $formulaire = $this->formulaireProduit($client, $produit);
        $formulaire->remove('Product[versionSoumise]');
        $formulaire['Product[stock]'] = '99';

        $client->submit($formulaire);

        self::assertResponseRedirects(null, 303, 'Version absente : conflit, pas d\'erreur 500.');
        self::assertSame([self::MESSAGE_CONFLIT], $this->flashes($client, 'danger'));
        self::assertSame(5, $this->relire(Product::class, $produit)->getStock());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function versionsInvalides(): iterable
    {
        yield 'texte' => ['abc'];
        yield 'négative' => ['-1'];
        yield 'décimale' => ['1.5'];
        yield 'vide' => [''];
        yield 'injection' => ['1; DROP TABLE product'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('versionsInvalides')]
    public function testUneVersionNonNumeriqueEstRefusee(string $valeur): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5);
        $formulaire = $this->formulaireProduit($client, $produit);
        $formulaire['Product[versionSoumise]'] = $valeur;
        $formulaire['Product[stock]'] = '99';

        $client->submit($formulaire);

        self::assertResponseRedirects(null, 303, 'Version invalide : conflit, pas d\'erreur 500.');
        self::assertSame([self::MESSAGE_CONFLIT], $this->flashes($client, 'danger'));
        self::assertSame(5, $this->relire(Product::class, $produit)->getStock(), 'Le produit ne doit pas changer.');
    }

    public function testLeConflitNeSurvientQueSurLEdition(): void
    {
        $client = $this->clientAdmin();
        $this->produit();

        $client->request('GET', '/admin/product');

        self::assertResponseIsSuccessful('La liste des produits ne dépend pas de la version.');
        self::assertCount(0, $this->flashes($client, 'danger'));
    }

    // --- Saisie des prix (MoneyField, input: integer) ---

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function prixSaisis(): iterable
    {
        yield '19,99 €' => ['19,99', 1_999];
        yield '899,00 €' => ['899,00', 89_900];
        yield 'entier 12 €' => ['12', 1_200];
        yield '0,01 €' => ['0,01', 1];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('prixSaisis')]
    public function testLePrixSaisiEnEurosEstStockeEnCentimes(string $saisie, int $centimesAttendus): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5, 5_000);
        $formulaire = $this->formulaireProduit($client, $produit);
        $formulaire['Product[priceInCents]'] = $saisie;

        $client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame($centimesAttendus, $this->relire(Product::class, $produit)->getPriceInCents(), \sprintf('« %s » doit être stocké en %d centimes, sans arrondi flottant.', $saisie, $centimesAttendus));
    }

    public function testLePrixExistantEstAfficheEnEurosDansLeFormulaire(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5, 89_900);

        $formulaire = $this->formulaireProduit($client, $produit);

        self::assertSame('899,00', $formulaire['Product[priceInCents]']->getValue());
    }

    public function testUnPrixSansModificationResteIdentiqueAuCentime(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(5, 1_999);
        $formulaire = $this->formulaireProduit($client, $produit);

        $client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame(1_999, $this->relire(Product::class, $produit)->getPriceInCents(), 'Aller-retour du formulaire sans dérive (19,99 € = 1999).');
    }

    // --- Flash échappé ---

    public function testLeFlashDeSuppressionEchappeLeNomDeLaCategorie(): void
    {
        $client = $this->clientAdmin();
        $nom = '<img src=x onerror=alert(1)>';
        $categorie = CategoryFactory::createOne(['name' => $nom, 'slug' => 'categorie-piegee']);
        ProductFactory::createOne(['category' => $categorie, 'imageFilename' => null]);
        $crawler = $client->request('GET', '/admin/category');
        $jeton = $crawler->filter('#action-confirmation-form input[name="token"]')->attr('value');

        $client->request('POST', '/admin/category/'.$categorie->getId()->toRfc4122().'/delete', ['token' => $jeton]);
        self::assertResponseRedirects();
        $client->followRedirect();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('contient des produits', $html, 'Le flash de refus doit être affiché.');
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html, 'Le nom doit apparaître échappé.');
        self::assertStringNotContainsString('<img src=x onerror=alert(1)>', $html, 'La balise ne doit jamais être injectée telle quelle.');
        self::assertNotNull($this->em()->find(Category::class, $categorie->getId()));
    }

    // --- Confirmation sans JavaScript inline ---

    public function testLaTransitionUtiliseDataConfirmSansOnsubmitNiRaw(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(10);
        $commande = OrderFactory::createOne(['reference' => 'RHY-2026-000001', 'lines' => [[$produit, 1]]]);
        $workflow = static::getContainer()->get('state_machine.order_process');
        $workflow->apply($commande, 'checkout');
        $workflow->apply($commande, 'pay', ['payment_reference' => 'FAKE-TEST-1']);
        $this->em()->flush();

        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        $formulaire = $crawler->filter('form[action$="/expedier"]');
        self::assertCount(1, $formulaire, 'Le formulaire d\'expédition doit être présent.');
        self::assertNotNull($formulaire->attr('data-confirm'), 'La confirmation passe par data-confirm.');
        self::assertStringContainsString('Confirmer l\'action', (string) $formulaire->attr('data-confirm'));
        self::assertNull($formulaire->attr('onsubmit'), 'Aucun onsubmit inline.');
        self::assertDoesNotMatchRegularExpression('/\sonsubmit\s*=/i', (string) $client->getResponse()->getContent(), 'Aucun onsubmit dans la page (CSP).');
    }

    public function testLeLibelleDeConfirmationEstEchappeDansLAttribut(): void
    {
        $client = $this->clientAdmin();
        $produit = $this->produit(10);
        $commande = OrderFactory::createOne(['reference' => 'RHY-2026-000001', 'lines' => [[$produit, 1]]]);
        static::getContainer()->get('state_machine.order_process')->apply($commande, 'checkout');
        $this->em()->flush();

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        // « Annuler » contient l'apostrophe de « l'action » : elle doit être échappée dans l'attribut HTML.
        $html = (string) $client->getResponse()->getContent();
        self::assertMatchesRegularExpression('/data-confirm="Confirmer l(\'|&#039;|&#39;)action/', $html, 'L\'attribut data-confirm doit être entre guillemets doubles, apostrophe échappée ou littérale.');
        self::assertStringNotContainsString('|raw', $html);
    }

    public function testLesPagesAdminPortentUneCspAvecNonce(): void
    {
        $client = $this->clientAdmin();

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $csp = (string) $client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertSame(1, preg_match("/script-src[^;]*'nonce-([A-Za-z0-9+\\/=_-]+)'/", $csp, $correspondance), 'script-src doit porter un nonce : '.$csp);
        self::assertGreaterThan(0, $client->getCrawler()->filter('script[nonce="'.$correspondance[1].'"]')->count(), 'Les scripts du back-office doivent porter le nonce.');
    }

    // --- Journal d'audit des rôles ---

    private function fichierJournal(): string
    {
        return static::getContainer()->getParameter('kernel.logs_dir').'/admin_test.log';
    }

    private function tailleJournal(): int
    {
        clearstatcache(true, $this->fichierJournal());

        return is_file($this->fichierJournal()) ? (int) filesize($this->fichierJournal()) : 0;
    }

    /** Contenu ajouté au journal depuis la taille donnée. */
    private function journalDepuis(int $debut): string
    {
        clearstatcache(true, $this->fichierJournal());

        return is_file($this->fichierJournal()) ? substr((string) file_get_contents($this->fichierJournal()), $debut) : '';
    }

    private function soumettreRoles(KernelBrowser $client, User $cible, bool $admin, ?string $prenom = null): void
    {
        $crawler = $client->request('GET', '/admin/user/'.$cible->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form[name="User"]')->form();
        /** @var ChoiceFormField $roles */
        $roles = $formulaire['User[roles]'];
        $roles->select($admin ? ['ROLE_ADMIN'] : []);
        if (null !== $prenom) {
            $formulaire['User[firstName]'] = $prenom;
        }
        $client->submit($formulaire);
    }

    public function testUnePromotionEstJournaliseeAvecLesRolesAvantEtApres(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::new()->admin()->create(['email' => 'chef@rhythmika.test']));
        $cible = UserFactory::createOne(['email' => 'cible@rhythmika.test']);
        $debut = $this->tailleJournal();

        $this->soumettreRoles($client, $cible, true);

        self::assertResponseRedirects();
        $journal = $this->journalDepuis($debut);
        self::assertStringContainsString('Rôles d\'un utilisateur modifiés depuis le back-office', $journal);
        self::assertStringContainsString('"admin":"chef@rhythmika.test"', $journal);
        self::assertStringContainsString('"cible":"cible@rhythmika.test"', $journal);
        self::assertStringContainsString('"roles_avant":["ROLE_USER"]', $journal);
        self::assertStringContainsString('"roles_apres":["ROLE_ADMIN","ROLE_USER"]', $journal);
        self::assertStringContainsString('"action":"promotion"', $journal);
        self::assertContains('ROLE_ADMIN', $this->relire(User::class, $cible)->getRoles());
    }

    public function testUneRetrogradationEstJournalisee(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::new()->admin()->create(['email' => 'chef@rhythmika.test']));
        $cible = UserFactory::new()->admin()->create(['email' => 'ancien@rhythmika.test']);
        $debut = $this->tailleJournal();

        $this->soumettreRoles($client, $cible, false);

        $journal = $this->journalDepuis($debut);
        self::assertStringContainsString('"cible":"ancien@rhythmika.test"', $journal);
        self::assertStringContainsString('"roles_avant":["ROLE_ADMIN","ROLE_USER"]', $journal);
        self::assertStringContainsString('"roles_apres":["ROLE_USER"]', $journal);
        self::assertStringContainsString('"action":"retrogradation"', $journal);
    }

    public function testAucuneEntreeSiLesRolesNeChangentPas(): void
    {
        $client = $this->clientAdmin();
        $cible = UserFactory::createOne(['email' => 'cible@rhythmika.test']);
        $debut = $this->tailleJournal();

        $this->soumettreRoles($client, $cible, false, 'Nouveau prénom');

        self::assertResponseRedirects();
        self::assertSame('Nouveau prénom', $this->relire(User::class, $cible)->getFirstName(), 'La modification a bien été enregistrée.');
        self::assertStringNotContainsString('Rôles d\'un utilisateur', $this->journalDepuis($debut), 'Rôles inchangés : rien à journaliser.');
    }

    public function testUneAutoRetrogradationRefuseeNEstPasJournalisee(): void
    {
        $client = $this->creerClient();
        $admin = UserFactory::new()->admin()->create(['email' => 'moi@rhythmika.test']);
        $client->loginUser($admin);
        $debut = $this->tailleJournal();

        $this->soumettreRoles($client, $admin, false);

        self::assertContains('ROLE_ADMIN', $this->relire(User::class, $admin)->getRoles(), 'Le rôle est conservé.');
        self::assertStringNotContainsString('Rôles d\'un utilisateur', $this->journalDepuis($debut), 'Une tentative refusée ne change aucun rôle : pas d\'entrée.');
    }
}
