<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AuthentificationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** En-tête Origin exigé par la protection CSRF « stateless » (sans JavaScript dans les tests). */
    private const ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];

    private const MOT_DE_PASSE_VALIDE = 'un-mot-de-passe-solide-2026';

    public function testPagesConnexionEtInscriptionAffichees(): void
    {
        $client = $this->creerClient();

        $client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_username"]');
        self::assertSelectorExists('form input[name="_csrf_token"]');

        $client->request('GET', '/inscription');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="registration_form[email]"]');
    }

    public function testConnexionReussie(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'client@test.fr', 'firstName' => 'Camille']);

        $this->seConnecter($client, 'client@test.fr', 'password');

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorTextContains('header', 'Camille');
        self::assertSelectorExists('header form[action="/deconnexion"]');
    }

    public function testConnexionEchoueeAfficheUnMessageGenerique(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'client@test.fr']);

        // Mauvais mot de passe pour un compte existant, puis compte inexistant : même message.
        $this->seConnecter($client, 'client@test.fr', 'mauvais');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides.');

        $this->seConnecter($client, 'inconnu@test.fr', 'mauvais');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides.');
    }

    public function testJetonCsrfInvalideRefuse(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'client@test.fr']);

        $client->request('POST', '/connexion', [
            '_username' => 'client@test.fr',
            '_password' => 'password',
            '_csrf_token' => 'jeton-invalide',
        ], [], self::ORIGIN);

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'CSRF invalide');
        self::assertNull($this->utilisateurConnecte($client), 'Aucune connexion avec un jeton CSRF invalide.');
    }

    public function testTropDeTentativesBloqueLaConnexion(): void
    {
        $client = $this->creerClient();
        $client->disableReboot();
        UserFactory::createOne(['email' => 'client@test.fr']);

        for ($i = 0; $i < 6; ++$i) {
            $this->seConnecter($client, 'client@test.fr', 'mauvais');
        }
        // Le compteur est atteint : même le bon mot de passe est refusé.
        $this->seConnecter($client, 'client@test.fr', 'password');
        $client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'tentatives de connexion ont échoué');
    }

    public function testDeconnexion(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/');
        $client->submit($client->getCrawler()->filter('header form[action="/deconnexion"]')->first()->form(), [], self::ORIGIN);

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorExists('header a[href="/connexion"]');
        self::assertSelectorNotExists('header form[action="/deconnexion"]');
    }

    public function testDeconnexionAvecJetonInvalideRefusee(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', '/deconnexion', ['_csrf_token' => 'jeton-invalide'], [], self::ORIGIN);
        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful('L\'utilisateur doit rester connecté.');
    }

    public function testInscriptionValide(): void
    {
        $client = $this->creerClient();

        $this->sInscrire($client, ['email' => 'Nouveau@Test.fr']);

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'compte a bien été créé');

        $utilisateur = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'nouveau@test.fr']);
        self::assertInstanceOf(User::class, $utilisateur);
        self::assertSame(['ROLE_USER'], $utilisateur->getRoles(), 'Seul ROLE_USER est attribué.');
        self::assertNotSame(self::MOT_DE_PASSE_VALIDE, $utilisateur->getPassword(), 'Le mot de passe doit être haché.');
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, self::MOT_DE_PASSE_VALIDE));
        self::assertSame('nouveau@test.fr', $this->utilisateurConnecte($client)?->getUserIdentifier(), 'L\'utilisateur est connecté après l\'inscription.');
    }

    public function testInscriptionIgnoreUnRoleInjecte(): void
    {
        $client = $this->creerClient();
        $crawler = $client->request('GET', '/inscription');
        $formulaire = $crawler->selectButton('Créer mon compte')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['registration_form'] = array_merge($valeurs['registration_form'], [
            'firstName' => 'Pirate', 'lastName' => 'Test', 'email' => 'pirate@test.fr',
            'plainPassword' => ['first' => self::MOT_DE_PASSE_VALIDE, 'second' => self::MOT_DE_PASSE_VALIDE],
            'roles' => ['ROLE_ADMIN'],
        ]);
        $client->request('POST', '/inscription', $valeurs, [], self::ORIGIN);

        $utilisateur = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'pirate@test.fr']);
        // Le champ « roles » n'existe pas dans le formulaire : l'envoi est rejeté (champ supplémentaire) et, en tout cas, aucun admin n'est créé.
        self::assertResponseStatusCodeSame(422);
        self::assertNull($utilisateur, 'Aucun compte ne doit être créé avec un champ roles injecté.');
    }

    public function testInscriptionEmailDejaPris(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'pris@test.fr']);

        $this->sInscrire($client, ['email' => 'pris@test.fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'déjà utilisée');
    }

    public function testInscriptionMotsDePasseDifferents(): void
    {
        $client = $this->creerClient();

        $this->sInscrire($client, ['second' => self::MOT_DE_PASSE_VALIDE.'x']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'ne correspondent pas');
    }

    public function testInscriptionMotDePasseTropCourt(): void
    {
        $client = $this->creerClient();

        $this->sInscrire($client, ['first' => 'court', 'second' => 'court']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'au moins 12 caractères');
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'nouveau@test.fr']));
    }

    public function testInscriptionLimiteeEnDebit(): void
    {
        $client = $this->creerClient();

        // 5 soumissions invalides acceptées (422), la 6e est refusée (429).
        for ($i = 0; $i < 5; ++$i) {
            $this->sInscrire($client, ['first' => 'court', 'second' => 'court']);
            self::assertResponseStatusCodeSame(422);
        }
        $this->sInscrire($client);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('body', 'Trop d\'inscriptions');
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'nouveau@test.fr']));
    }

    public function testInscriptionSansJetonCsrfRefusee(): void
    {
        $client = $this->creerClient();

        $client->request('POST', '/inscription', ['registration_form' => [
            'firstName' => 'A', 'lastName' => 'B', 'email' => 'csrf@test.fr',
            'plainPassword' => ['first' => self::MOT_DE_PASSE_VALIDE, 'second' => self::MOT_DE_PASSE_VALIDE],
            '_token' => 'jeton-invalide',
        ]], [], self::ORIGIN);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'csrf@test.fr']));
    }

    public function testCompteRedirigeUnAnonymeVersLaConnexion(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testCompteAccessibleAuxUtilisateursConnectes(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne(['email' => 'moi@test.fr', 'firstName' => 'Camille']));

        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'moi@test.fr');
    }

    public function testUtilisateurConnecteRedirigeDepuisConnexionEtInscription(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/connexion');
        self::assertResponseRedirects('/');

        $client->request('GET', '/inscription');
        self::assertResponseRedirects('/');
    }

    /**
     * Aucune route /admin n'existe encore (étape 11) : le routeur répond 404 avant le pare-feu.
     * On vérifie donc la règle d'access_control elle-même, ainsi que la hiérarchie des rôles.
     */
    public function testAccessControlAdminReserveAuRoleAdmin(): void
    {
        static::createClient();
        $conteneur = static::getContainer();

        $regle = $conteneur->get('security.access_map')->getPatterns(Request::create('/admin/produits'));
        self::assertSame(['ROLE_ADMIN'], $regle[0]);

        $regleCompte = $conteneur->get('security.access_map')->getPatterns(Request::create('/compte'));
        self::assertSame(['ROLE_USER'], $regleCompte[0]);

        $hierarchie = $conteneur->get(RoleHierarchyInterface::class);
        self::assertContains('ROLE_USER', $hierarchie->getReachableRoleNames(['ROLE_ADMIN']));
        self::assertNotContains('ROLE_ADMIN', $hierarchie->getReachableRoleNames(['ROLE_USER']));
    }

    public function testLiensDuHeaderSelonEtatDeConnexion(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/');
        self::assertSelectorExists('header a[href="/connexion"]');
        self::assertSelectorExists('header a[href="/inscription"]');

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/');
        self::assertSelectorNotExists('header a[href="/connexion"]');
        self::assertSelectorExists('header a[href="/compte"]');
    }

    /** Crée le client et vide le compteur de tentatives de connexion (stocké dans le cache, hors base). */
    private function creerClient(): KernelBrowser
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::getContainer()->get('limiter.registration')->create('127.0.0.1')->reset();

        return $client;
    }

    private function seConnecter(KernelBrowser $client, string $email, string $motDePasse): void
    {
        $crawler = $client->request('GET', '/connexion');
        $formulaire = $crawler->selectButton('Se connecter')->form(['_username' => $email, '_password' => $motDePasse]);
        $client->submit($formulaire, [], self::ORIGIN);
    }

    /**
     * @param array<string, string> $surcharges clés : firstName, lastName, email, first, second
     */
    private function sInscrire(KernelBrowser $client, array $surcharges = []): void
    {
        $donnees = $surcharges + [
            'firstName' => 'Camille', 'lastName' => 'Moreau', 'email' => 'nouveau@test.fr',
            'first' => self::MOT_DE_PASSE_VALIDE, 'second' => self::MOT_DE_PASSE_VALIDE,
        ];
        $crawler = $client->request('GET', '/inscription');
        $formulaire = $crawler->selectButton('Créer mon compte')->form([
            'registration_form[firstName]' => $donnees['firstName'],
            'registration_form[lastName]' => $donnees['lastName'],
            'registration_form[email]' => $donnees['email'],
            'registration_form[plainPassword][first]' => $donnees['first'],
            'registration_form[plainPassword][second]' => $donnees['second'],
        ]);
        $client->submit($formulaire, [], self::ORIGIN);
    }

    private function utilisateurConnecte(KernelBrowser $client): ?User
    {
        $client->request('GET', '/compte');
        if (!$client->getResponse()->isSuccessful()) {
            return null;
        }

        $jeton = static::getContainer()->get('security.token_storage')->getToken();
        $utilisateur = $jeton?->getUser();

        return $utilisateur instanceof User ? $utilisateur : null;
    }
}
