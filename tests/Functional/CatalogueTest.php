<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\ProductLevel;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\PriceFormatter;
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
}
