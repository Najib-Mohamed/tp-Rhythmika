<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\ProductLevel;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\PriceFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testAccueilRepond200(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200, 'La page d\'accueil doit répondre 200.');
    }

    public function testCatalogueNeListeQueLesProduitsActifs(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Batteries', 'slug' => 'batteries']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Caisse claire active']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Cymbale cachee', 'isActive' => false]);

        $client->request('GET', '/produits');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.product-card', 'Seul le produit actif doit être listé.');
        self::assertSelectorTextContains('body', 'Caisse claire active');
        self::assertStringNotContainsString('Cymbale cachee', (string) $client->getResponse()->getContent(), 'Un produit inactif ne doit pas apparaître.');
    }

    public function testPaginationATreizeProduitsDonneDeuxPages(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Batteries', 'slug' => 'batteries']);
        ProductFactory::createMany(13, ['category' => $categorie]);

        $client->request('GET', '/produits');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(12, '.product-card', 'La première page doit contenir 12 produits.');

        $client->request('GET', '/produits?page=2');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.product-card', 'La deuxième page doit contenir le 13e produit.');
    }

    public function testPageHorsLimiteRepond404(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(13);

        $client->request('GET', '/produits?page=3');

        self::assertResponseStatusCodeSame(404, 'Une page au-delà de la dernière doit répondre 404.');
    }

    public function testFiltreParCategorie(): void
    {
        $client = static::createClient();
        $batteries = CategoryFactory::createOne(['name' => 'Batteries', 'slug' => 'batteries']);
        $cymbales = CategoryFactory::createOne(['name' => 'Cymbales', 'slug' => 'cymbales']);
        ProductFactory::createOne(['category' => $batteries, 'name' => 'Kit studio']);
        ProductFactory::createOne(['category' => $cymbales, 'name' => 'Ride bronze']);

        $client->request('GET', '/produits?categorie=cymbales');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.product-card');
        self::assertSelectorTextContains('.product-card__title', 'Ride bronze');
    }

    public function testFiltreParNiveau(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Baguettes debutant', 'level' => ProductLevel::Beginner]);
        ProductFactory::createOne(['name' => 'Pedale pro', 'level' => ProductLevel::Advanced]);

        $client->request('GET', '/produits?niveau=advanced');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.product-card');
        self::assertSelectorTextContains('.product-card__title', 'Pedale pro');
    }

    public function testFiltresCategorieEtNiveauCombines(): void
    {
        $client = static::createClient();
        $batteries = CategoryFactory::createOne(['name' => 'Batteries', 'slug' => 'batteries']);
        $cymbales = CategoryFactory::createOne(['name' => 'Cymbales', 'slug' => 'cymbales']);
        ProductFactory::createOne(['category' => $batteries, 'name' => 'Kit debutant', 'level' => ProductLevel::Beginner]);
        ProductFactory::createOne(['category' => $batteries, 'name' => 'Kit expert', 'level' => ProductLevel::Advanced]);
        ProductFactory::createOne(['category' => $cymbales, 'name' => 'Crash expert', 'level' => ProductLevel::Advanced]);

        $client->request('GET', '/produits?categorie=batteries&niveau=advanced');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.product-card');
        self::assertSelectorTextContains('.product-card__title', 'Kit expert');
    }

    public function testNiveauInvalideRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/produits?niveau=maitre-zen');

        self::assertResponseStatusCodeSame(404, 'Un niveau invalide doit répondre 404.');
    }

    public function testCategorieInconnueRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/produits?categorie=inexistante');

        self::assertResponseStatusCodeSame(404, 'Une catégorie inconnue doit répondre 404.');
    }

    public function testPageCategorieRedirigeEn301VersCatalogueFiltre(): void
    {
        $client = static::createClient();
        CategoryFactory::createOne(['name' => 'Batteries', 'slug' => 'batteries']);

        $client->request('GET', '/categorie/batteries');

        self::assertResponseStatusCodeSame(301, 'La page catégorie doit rediriger définitivement.');
        self::assertResponseRedirects('/produits?categorie=batteries', 301);
    }

    public function testPageCategorieInconnueRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/categorie/inconnue');

        self::assertResponseStatusCodeSame(404, 'Un slug de catégorie inconnu doit répondre 404.');
    }

    public function testFicheProduitAfficheNomEtPrixFormate(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Caisse claire 14 pouces', 'priceInCents' => 129900]);

        $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Caisse claire 14 pouces');
        $prixAttendu = (new PriceFormatter())->format(129900);
        self::assertStringContainsString($prixAttendu, (string) $client->getResponse()->getContent(), 'Le prix doit être affiché formaté depuis les centimes.');
    }

    public function testFicheProduitInactifRepond404(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['isActive' => false]);

        $client->request('GET', '/produit/'.$produit->getId());

        self::assertResponseStatusCodeSame(404, 'Un produit inactif ne doit pas être accessible.');
    }

    public function testFicheProduitUuidInconnuRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/produit/'.(new UuidV7())->toRfc4122());

        self::assertResponseStatusCodeSame(404, 'Un UUID inconnu doit répondre 404.');
    }

    public function testFicheProduitIdentifiantNonUuidRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/produit/12');

        self::assertResponseStatusCodeSame(404, 'Un identifiant qui n\'est pas un UUID doit répondre 404.');
    }

    public function testFiltreParBudgetMaximumEnEuros(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Baguettes pas cheres', 'priceInCents' => 1990]);
        ProductFactory::createOne(['name' => 'Pile a la limite', 'priceInCents' => 20000]);
        ProductFactory::createOne(['name' => 'Kit trop cher', 'priceInCents' => 20001]);

        $client->request('GET', '/produits?prixMax=200');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.product-card', 'prixMax=200 doit retenir les produits à 200,00 € ou moins (bornes incluses).');
        $contenu = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Pile a la limite', $contenu, 'Le produit exactement à 200,00 € doit être inclus.');
        self::assertStringNotContainsString('Kit trop cher', $contenu, 'Un produit à 200,01 € doit être exclu.');
    }

    public function testFiltresBudgetNiveauEtCategorieCombines(): void
    {
        $client = static::createClient();
        $batteries = CategoryFactory::createOne(['name' => 'Batteries', 'slug' => 'batteries']);
        ProductFactory::createOne(['category' => $batteries, 'name' => 'Kit eco debutant', 'level' => ProductLevel::Beginner, 'priceInCents' => 9900]);
        ProductFactory::createOne(['category' => $batteries, 'name' => 'Kit eco expert', 'level' => ProductLevel::Advanced, 'priceInCents' => 9900]);
        ProductFactory::createOne(['category' => $batteries, 'name' => 'Kit luxe debutant', 'level' => ProductLevel::Beginner, 'priceInCents' => 90000]);

        $client->request('GET', '/produits?categorie=batteries&niveau=beginner&prixMax=100');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.product-card');
        self::assertSelectorTextContains('.product-card__title', 'Kit eco debutant');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function prixMaxInvalides(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'négatif' => ['-5'];
        yield 'non numérique' => ['abc'];
        yield 'trop élevé' => ['1000001'];
    }

    #[DataProvider('prixMaxInvalides')]
    public function testPrixMaxInvalideRepond404(string $valeur): void
    {
        $client = static::createClient();
        $client->request('GET', '/produits', ['prixMax' => $valeur]);

        self::assertResponseStatusCodeSame(404, "prixMax={$valeur} doit être rejeté.");
    }

    public function testParametresVidesDuFormulaireSontIgnores(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(2);

        // Les radios « Toutes / Tous » du formulaire envoient des valeurs vides.
        $client->request('GET', '/produits?categorie=&niveau=&prixMax=');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.product-card', 'Des filtres vides ne doivent rien filtrer.');
    }

    public function testLaPaginationConserveLeBudgetMaximum(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(13, ['priceInCents' => 5000]);

        $crawler = $client->request('GET', '/produits?prixMax=100');

        self::assertResponseIsSuccessful();
        $liens = $crawler->filter('nav.pagination a[rel="next"]');
        self::assertCount(1, $liens, 'La page suivante doit être proposée.');
        self::assertStringContainsString('prixMax=100', (string) $liens->attr('href'), 'Le budget doit être conservé dans les liens de pagination.');
    }

    public function testCarteProduitEnRuptureAfficheLeBadgeEtUnBoutonDesactive(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Cymbale epuisee', 'stock' => 0]);

        $crawler = $client->request('GET', '/produits');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.product-card', 'Rupture de stock');
        self::assertCount(1, $crawler->filter('.product-card button[disabled]'), 'Le bouton d\'une carte en rupture doit être désactivé.');
        self::assertStringNotContainsString('addToCart', (string) $client->getResponse()->getContent(), 'Aucun appel JavaScript factice ne doit subsister.');
    }

    public function testAccueilAfficheLeNombreReelDeProduitsActifsParCategorie(): void
    {
        $client = static::createClient();
        $cymbales = CategoryFactory::createOne(['name' => 'Cymbales', 'slug' => 'cymbales']);
        CategoryFactory::createOne(['name' => 'Categorie vide', 'slug' => 'vide']);
        ProductFactory::createMany(3, ['category' => $cymbales]);
        ProductFactory::createOne(['category' => $cymbales, 'isActive' => false]);

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $cartes = $crawler->filter('#categories a[href*="categorie=cymbales"]');
        self::assertCount(1, $cartes, 'La catégorie avec produits doit être mise en avant.');
        self::assertStringContainsString('3 instruments', $cartes->text(), 'Seuls les produits actifs doivent être comptés.');
        self::assertStringNotContainsString('Categorie vide', (string) $client->getResponse()->getContent(), 'Une catégorie sans produit actif ne doit pas être mise en avant.');
    }

    public function testLeLayoutNeChargePasTailwindDepuisUnCdn(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('cdn.tailwindcss.com', (string) $client->getResponse()->getContent());
        self::assertSelectorExists('header[data-controller~="mobile-menu"]', 'L\'en-tête doit piloter le menu mobile via Stimulus.');
    }
}
