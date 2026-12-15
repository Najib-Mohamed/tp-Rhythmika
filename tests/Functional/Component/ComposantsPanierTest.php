<?php

declare(strict_types=1);

namespace App\Tests\Functional\Component;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Tests des Live Components du panier (AddToCartButtonComponent, CartLiveComponent, CartCounter).
 *
 * Technique de partage de session : le KernelBrowser est créé par le test, on y pose un cookie de session
 * (stockage `mock_file` en environnement de test) puis on le transmet à createLiveComponent(). Chaque requête
 * Live réutilise donc la même session ; le contenu du panier se prépare et se relit via ce même identifiant.
 */
final class ComposantsPanierTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;
    private string $sessionId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->preparerSession([]);
    }

    /**
     * @param array<string, int> $contenu
     */
    private function preparerSession(array $contenu): void
    {
        $session = static::getContainer()->get('session.factory')->createSession();
        if ([] !== $contenu) {
            $session->set(CartService::SESSION_KEY, $contenu);
        } else {
            $session->set('_init', 1); // force la persistance d'une session vide
        }
        $session->save();
        $this->sessionId = $session->getId();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $this->sessionId));
    }

    /**
     * @return array<string, int>
     */
    private function panierEnSession(): array
    {
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->setId($this->sessionId);
        $session->start();

        return $session->get(CartService::SESSION_KEY, []);
    }

    private function produit(int $stock = 10, int $prix = 1000, string $nom = 'Produit test'): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'name' => $nom.' '.bin2hex(random_bytes(3)),
            'priceInCents' => $prix,
            'stock' => $stock,
        ]);
    }

    private function cle(Product $produit): string
    {
        return $produit->getId()->toRfc4122();
    }

    // ---------- AddToCartButtonComponent ----------

    public function testAjouterAuPanierAjouteLeProduitEtEmetCartUpdated(): void
    {
        $produit = $this->produit(10);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit), 'quantity' => 2], $this->client);

        $composant->call('add');

        self::assertSame([$this->cle($produit) => 2], $this->panierEnSession(), 'Le produit doit être ajouté au panier en session.');
        $this->assertComponentEmitEvent($composant, 'cart:updated');
        /** @var array{payload: array{type: string}}|null $notification */
        $notification = $composant->getDispatchedBrowserEvent($composant->render(), 'cart:notify');
        self::assertNotNull($notification, 'Une notification navigateur est attendue.');
        self::assertSame('success', $notification['payload']['type']);
    }

    public function testAjouterDeuxFoisCumuleLesQuantites(): void
    {
        $produit = $this->produit(10);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit)], $this->client);

        $composant->call('add');
        $composant->call('add');

        self::assertSame([$this->cle($produit) => 2], $this->panierEnSession());
    }

    public function testProduitEnRuptureNEstPasAjouteEtNotifieUneErreur(): void
    {
        $produit = $this->produit(0);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit)], $this->client);

        $composant->call('add');

        self::assertSame([], $this->panierEnSession(), 'Rien ne doit être ajouté pour un produit en rupture.');
        /** @var array{payload: array{type: string}}|null $notification */
        $notification = $composant->getDispatchedBrowserEvent($composant->render(), 'cart:notify');
        self::assertNotNull($notification);
        self::assertSame('error', $notification['payload']['type']);
    }

    public function testProduitInactifNEstPasAjoute(): void
    {
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'stock' => 5, 'isActive' => false]);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit)], $this->client);

        $composant->call('add');

        self::assertSame([], $this->panierEnSession());
    }

    public function testStockDejaAtteintNotifieUnAvertissement(): void
    {
        $produit = $this->produit(2);
        $this->preparerSession([$this->cle($produit) => 2]);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit)], $this->client);

        $composant->call('add');

        self::assertSame([$this->cle($produit) => 2], $this->panierEnSession());
        /** @var array{payload: array{type: string}}|null $notification */
        $notification = $composant->getDispatchedBrowserEvent($composant->render(), 'cart:notify');
        self::assertNotNull($notification);
        self::assertSame('warning', $notification['payload']['type']);
        $this->assertComponentNotEmitEvent($composant, 'cart:updated');
    }

    public function testQuantiteSaisieHorsBornesEstRamenee(): void
    {
        $produit = $this->produit(3);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit), 'withQuantity' => true], $this->client);

        $composant->set('quantity', 500);
        self::assertSame(3, $composant->component()->quantity, 'Plafonnée au stock au re-rendu.');

        $composant->set('quantity', -4);
        self::assertSame(1, $composant->component()->quantity, 'Relevée à 1 au re-rendu.');
    }

    public function testBoutonEnRuptureAfficheRuptureDeStock(): void
    {
        $produit = $this->produit(0);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit)], $this->client);

        self::assertStringContainsString('Rupture de stock', $composant->render()->toString());
    }

    // ---------- CartLiveComponent ----------

    public function testPanierVideAfficheLeMessage(): void
    {
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        self::assertStringContainsString('Votre panier est vide', $composant->render()->toString());
        self::assertCount(0, $composant->render()->crawler()->filter('.cart-row'));
    }

    public function testAjouterUtiliseLaQuantiteEcriteDansLeModele(): void
    {
        $produit = $this->produit(10);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit), 'withQuantity' => true], $this->client);

        $composant->set('quantity', 4);
        $composant->call('add');

        self::assertSame([$this->cle($produit) => 4], $this->panierEnSession());
    }

    public function testAjouterBorneLaQuantiteEcriteAuStock(): void
    {
        $produit = $this->produit(3);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit), 'withQuantity' => true], $this->client);

        $composant->set('quantity', 500);
        $composant->call('add');

        self::assertSame([$this->cle($produit) => 3], $this->panierEnSession());
    }

    public function testStepperClientEstRenduAvecLesBornes(): void
    {
        $produit = $this->produit(7);
        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['productId' => $this->cle($produit), 'withQuantity' => true], $this->client);

        $champ = $composant->render()->crawler()->filter('input[type=number][data-model="norender|quantity"]');
        self::assertCount(1, $champ);
        self::assertSame('1', $champ->attr('min'));
        self::assertSame('7', $champ->attr('max'));
    }

    public function testSetQuantityFixeLaQuantiteEtEmetCartUpdated(): void
    {
        $produit = $this->produit(10);
        $this->preparerSession([$this->cle($produit) => 2]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('setQuantity', ['id' => $this->cle($produit), 'quantity' => 5]);

        self::assertSame([$this->cle($produit) => 5], $this->panierEnSession());
        $this->assertComponentEmitEvent($composant, 'cart:updated');
    }

    public function testSetQuantityEstBorneAuStock(): void
    {
        $produit = $this->produit(3);
        $this->preparerSession([$this->cle($produit) => 1]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('setQuantity', ['id' => $this->cle($produit), 'quantity' => 50]);

        self::assertSame([$this->cle($produit) => 3], $this->panierEnSession());
    }

    public function testSetQuantityEstBorneA99(): void
    {
        $produit = $this->produit(500);
        $this->preparerSession([$this->cle($produit) => 1]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('setQuantity', ['id' => $this->cle($produit), 'quantity' => 1000]);

        self::assertSame([$this->cle($produit) => 99], $this->panierEnSession());
    }

    public function testSetQuantityEstRelevee(): void
    {
        $produit = $this->produit(10);
        $this->preparerSession([$this->cle($produit) => 3]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('setQuantity', ['id' => $this->cle($produit), 'quantity' => -2]);

        self::assertSame([$this->cle($produit) => 1], $this->panierEnSession(), 'Pour retirer un article, on utilise « remove ».');
    }

    public function testSetQuantityIgnoreUneLigneInconnue(): void
    {
        $present = $this->produit(10);
        $absent = $this->produit(10);
        $this->preparerSession([$this->cle($present) => 2]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('setQuantity', ['id' => $this->cle($absent), 'quantity' => 4]);

        self::assertSame([$this->cle($present) => 2], $this->panierEnSession());
    }

    public function testRenduPanierPorteLesDonneesPourLeCalculClient(): void
    {
        $produit = $this->produit(5, 1_999);
        $this->preparerSession([$this->cle($produit) => 2]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $ligne = $composant->render()->crawler()->filter('.cart-row');
        self::assertSame('1999', $ligne->attr('data-unit-price'));
        self::assertSame('2', $ligne->attr('data-quantity'));
        self::assertSame('5', $ligne->attr('data-max'));
    }

    public function testSupprimerUneLigne(): void
    {
        $a = $this->produit(10);
        $b = $this->produit(10);
        $this->preparerSession([$this->cle($a) => 2, $this->cle($b) => 1]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('remove', ['id' => $this->cle($a)]);

        self::assertSame([$this->cle($b) => 1], $this->panierEnSession());
        $this->assertComponentEmitEvent($composant, 'cart:updated');
        self::assertCount(1, $composant->render()->crawler()->filter('.cart-row'));
    }

    public function testSupprimerLeDernierProduitAfficheLePanierVide(): void
    {
        $produit = $this->produit(10);
        $this->preparerSession([$this->cle($produit) => 2]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('remove', ['id' => $this->cle($produit)]);

        self::assertSame([], $this->panierEnSession());
        self::assertStringContainsString('Votre panier est vide', $composant->render()->toString());
    }

    public function testIdentifiantInvalideNeCasseRien(): void
    {
        $produit = $this->produit(10);
        $this->preparerSession([$this->cle($produit) => 2]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('setQuantity', ['id' => 'pas-un-uuid', 'quantity' => 5]);
        $composant->call('remove', ['id' => 'pas-un-uuid']);

        self::assertSame([$this->cle($produit) => 2], $this->panierEnSession());
    }

    public function testSousTotalAfficheFormateEnCentimes(): void
    {
        $a = $this->produit(10, 12_500);
        $b = $this->produit(10, 4_990);
        $this->preparerSession([$this->cle($a) => 2, $this->cle($b) => 1]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $rendu = $composant->render()->crawler();

        // 2 x 125,00 + 49,90 = 299,90.
        self::assertStringContainsString('299,90', $rendu->filter('.cart-subtotal')->text());
        self::assertCount(2, $rendu->filter('.cart-row'));
    }

    public function testSousTotalSeMetAJourApresModification(): void
    {
        $produit = $this->produit(10, 1_999);
        $this->preparerSession([$this->cle($produit) => 1]);
        $composant = $this->createLiveComponent('CartLiveComponent', [], $this->client);

        $composant->call('setQuantity', ['id' => $this->cle($produit), 'quantity' => 2]);

        // 2 x 19,99 = 39,98.
        self::assertStringContainsString('39,98', $composant->render()->crawler()->filter('.cart-subtotal')->text());
    }

    // ---------- CartCounter ----------

    public function testCompteurAfficheLeBonNombreDArticles(): void
    {
        $a = $this->produit(10);
        $b = $this->produit(10);
        $this->preparerSession([$this->cle($a) => 2, $this->cle($b) => 3]);
        $composant = $this->createLiveComponent('CartCounter', [], $this->client);

        $rendu = $composant->render()->crawler();

        self::assertSame('Panier, 5 articles', $rendu->filter('a')->attr('aria-label'));
        self::assertSame('5', trim($rendu->filter('a span:last-child')->text()));
    }

    public function testCompteurAuSingulierPourUnArticle(): void
    {
        $produit = $this->produit(10);
        $this->preparerSession([$this->cle($produit) => 1]);
        $composant = $this->createLiveComponent('CartCounter', [], $this->client);

        self::assertSame('Panier, 1 article', $composant->render()->crawler()->filter('a')->attr('aria-label'));
    }

    public function testCompteurPanierVideMasqueLeBadge(): void
    {
        $composant = $this->createLiveComponent('CartCounter', [], $this->client);
        $rendu = $composant->render()->crawler();

        self::assertSame('Panier', $rendu->filter('a')->attr('aria-label'));
        self::assertCount(0, $rendu->filter('[aria-hidden="true"].tabular-nums'), 'Le badge ne doit pas être rendu.');
    }

    public function testCompteurSeRafraichitSurCartUpdated(): void
    {
        $produit = $this->produit(10);
        $composant = $this->createLiveComponent('CartCounter', [], $this->client);
        self::assertSame('Panier', $composant->render()->crawler()->filter('a')->attr('aria-label'));

        // Un ajout hors du composant, puis l'événement `cart:updated` reçu par le compteur.
        $this->preparerSession([$this->cle($produit) => 4]);
        $composant->emit('cart:updated');

        self::assertSame('Panier, 4 articles', $composant->render()->crawler()->filter('a')->attr('aria-label'));
    }

    public function testCompteurIgnoreLesProduitsDevenusIndisponibles(): void
    {
        $actif = $this->produit(10);
        $rupture = $this->produit(0);
        $this->preparerSession([$this->cle($actif) => 2, $this->cle($rupture) => 5]);
        $composant = $this->createLiveComponent('CartCounter', [], $this->client);

        self::assertSame('Panier, 2 articles', $composant->render()->crawler()->filter('a')->attr('aria-label'));
    }

    // ---------- CartPreview (modale de l'en-tête) ----------

    public function testApercuListeLesProduitsEtLeSousTotal(): void
    {
        $a = $this->produit(10, 12_500, 'Cajon');
        $b = $this->produit(10, 4_990, 'Bongos');
        $this->preparerSession([$this->cle($a) => 2, $this->cle($b) => 1]);
        $composant = $this->createLiveComponent('CartPreview', [], $this->client);

        $rendu = $composant->render()->crawler();

        self::assertCount(2, $rendu->filter('.cart-preview-row'));
        self::assertStringContainsString('Cajon', $rendu->filter('.cart-preview-row')->first()->text());
        // 2 x 125,00 + 49,90 = 299,90.
        self::assertStringContainsString('299,90', $rendu->filter('.cart-preview-subtotal')->text());
        self::assertSame('/panier', $rendu->selectLink('Voir mon panier')->attr('href'));
    }

    public function testApercuPanierVideAfficheEtatVideEtLienCatalogue(): void
    {
        $composant = $this->createLiveComponent('CartPreview', [], $this->client);
        $rendu = $composant->render()->crawler();

        self::assertStringContainsString('Votre panier est vide', $rendu->text());
        self::assertCount(0, $rendu->filter('.cart-preview-row'));
        self::assertSame('/produits', $rendu->selectLink('Voir la boutique')->attr('href'));
        self::assertCount(0, $rendu->selectLink('Voir mon panier'));
    }

    public function testApercuSeRafraichitSurCartUpdated(): void
    {
        $produit = $this->produit(10, 1_000);
        $composant = $this->createLiveComponent('CartPreview', [], $this->client);
        self::assertStringContainsString('Votre panier est vide', $composant->render()->crawler()->text());

        $this->preparerSession([$this->cle($produit) => 3]);
        $composant->emit('cart:updated');

        self::assertCount(1, $composant->render()->crawler()->filter('.cart-preview-row'));
    }

    /**
     * Non-régression : Live exige un seul élément racine. Le placeholder du chargement lazy
     * ne doit jamais apparaître dans le rendu réel (il était rendu à côté de la racine).
     */
    public function testApercuRenduAvecUnSeulElementRacineSansPlaceholder(): void
    {
        $composant = $this->createLiveComponent('CartPreview', [], $this->client);
        $html = trim($composant->render()->toString());

        self::assertStringNotContainsString('Chargement du panier', $html);
        self::assertStringStartsWith('<div', $html);

        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');
        $racines = array_filter(
            iterator_to_array($document->getElementsByTagName('body')->item(0)->childNodes),
            static fn (\DOMNode $noeud): bool => \XML_ELEMENT_NODE === $noeud->nodeType,
        );
        self::assertCount(1, $racines, 'Le composant doit rendre un seul élément racine.');
    }
}
