<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Tests\Unit\Entity\Fabrique;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests unitaires du panier : session réelle en mémoire, repository simulé (aucune base de données).
 */
final class CartServiceTest extends TestCase
{
    private Session $session;
    private CartService $panier;

    /** @var Stub&ProductRepository */
    private ProductRepository $depot;

    /** @var list<Product> Produits « connus » du faux dépôt (actifs uniquement renvoyés, comme la vraie requête). */
    private array $catalogue = [];

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        $pile = new RequestStack();
        $pile->push($requete);

        $this->catalogue = [];
        $this->depot = $this->createStub(ProductRepository::class);
        $this->depot->method('findActiveByUuids')->willReturnCallback(
            fn (array $uuids): array => array_values(array_filter(
                $this->catalogue,
                static fn (Product $p): bool => $p->isActive() && \in_array($p->getId()->toRfc4122(), $uuids, true),
            )),
        );

        $this->panier = new CartService($pile, $this->depot);
    }

    private function produit(int $stock = 10, int $prix = 1000, bool $actif = true, bool $dansCatalogue = true): Product
    {
        static $n = 0;
        ++$n;
        $produit = Fabrique::produit('Produit '.$n, $prix, $stock, 'produit-'.$n);
        $produit->setIsActive($actif);
        if ($dansCatalogue) {
            $this->catalogue[] = $produit;
        }

        return $produit;
    }

    private function cle(Product $produit): string
    {
        return $produit->getId()->toRfc4122();
    }

    // ---------- add ----------

    public function testAjouterCumuleLesQuantites(): void
    {
        $p = $this->produit(10);

        self::assertSame(2, $this->panier->add($p, 2));
        self::assertSame(3, $this->panier->add($p, 3));

        self::assertSame([$this->cle($p) => 5], $this->panier->getQuantities());
    }

    public function testAjouterEstPlafonneAuStock(): void
    {
        $p = $this->produit(4);

        self::assertSame(3, $this->panier->add($p, 3));
        self::assertSame(1, $this->panier->add($p, 5), 'Seule la quantité restante jusqu\'au stock est ajoutée.');
        self::assertSame(4, $this->panier->getQuantities()[$this->cle($p)]);
    }

    public function testAjouterEstPlafonneA99(): void
    {
        $p = $this->produit(500);

        self::assertSame(99, $this->panier->add($p, 250), 'La valeur de retour est la quantité réellement ajoutée.');
        self::assertSame(99, $this->panier->getQuantities()[$this->cle($p)]);
    }

    public function testAjouterRetourneZeroQuandLePlafondEstDejaAtteint(): void
    {
        $p = $this->produit(3);
        $this->panier->add($p, 3);

        self::assertSame(0, $this->panier->add($p, 1));
        self::assertSame(3, $this->panier->getQuantities()[$this->cle($p)]);
    }

    public function testAjouterQuantiteNulleOuNegativeEstIgnore(): void
    {
        $p = $this->produit(10);

        self::assertSame(0, $this->panier->add($p, 0));
        self::assertSame(0, $this->panier->add($p, -3));
        self::assertSame([], $this->panier->getQuantities());
    }

    public function testAjouterProduitInactifEstRefuse(): void
    {
        $p = $this->produit(10, actif: false);

        self::assertSame(0, $this->panier->add($p));
        self::assertSame([], $this->panier->getQuantities());
    }

    public function testAjouterProduitEnRuptureEstRefuse(): void
    {
        $p = $this->produit(0);

        self::assertSame(0, $this->panier->add($p));
        self::assertSame([], $this->panier->getQuantities());
    }

    // ---------- setQuantity ----------

    public function testSetQuantiteNormale(): void
    {
        $p = $this->produit(10);

        self::assertSame(4, $this->panier->setQuantity($p->getId(), 4));
        self::assertSame(7, $this->panier->setQuantity($this->cle($p), 7), 'Un UUID en chaîne est accepté.');
        self::assertSame([$this->cle($p) => 7], $this->panier->getQuantities());
    }

    public function testSetQuantiteZeroOuNegativeRetireLaLigne(): void
    {
        $p = $this->produit(10);
        $this->panier->add($p, 2);

        self::assertSame(0, $this->panier->setQuantity($p->getId(), 0));
        self::assertSame([], $this->panier->getQuantities());

        $this->panier->add($p, 2);
        self::assertSame(0, $this->panier->setQuantity($p->getId(), -5));
        self::assertSame([], $this->panier->getQuantities());
    }

    public function testSetQuantiteUuidInvalideNeFaitRien(): void
    {
        $p = $this->produit(10);
        $this->panier->add($p, 2);

        self::assertSame(0, $this->panier->setQuantity('pas-un-uuid', 3));
        self::assertSame([$this->cle($p) => 2], $this->panier->getQuantities());
    }

    public function testSetQuantiteProduitDisparuRetireLaLigne(): void
    {
        $p = $this->produit(10, dansCatalogue: false);
        $this->panier->add($p, 2);

        self::assertSame(0, $this->panier->setQuantity($p->getId(), 3));
        self::assertSame([], $this->panier->getQuantities());
    }

    public function testSetQuantiteDepassantLeStockEstPlafonnee(): void
    {
        $p = $this->produit(5);

        self::assertSame(5, $this->panier->setQuantity($p->getId(), 50));
        self::assertSame(5, $this->panier->getQuantities()[$this->cle($p)]);
    }

    // ---------- remove / clear ----------

    public function testSupprimerRetireUneSeuleLigne(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $this->panier->add($a, 1);
        $this->panier->add($b, 2);

        $this->panier->remove($a->getId());

        self::assertSame([$this->cle($b) => 2], $this->panier->getQuantities());
    }

    public function testSupprimerUuidInvalideEstIgnore(): void
    {
        $a = $this->produit();
        $this->panier->add($a, 1);

        $this->panier->remove('n-importe-quoi');

        self::assertSame([$this->cle($a) => 1], $this->panier->getQuantities());
    }

    public function testViderSupprimeToutLePanier(): void
    {
        $this->panier->add($this->produit(), 1);
        $this->panier->add($this->produit(), 1);

        $this->panier->clear();

        self::assertSame([], $this->panier->getQuantities());
        self::assertFalse($this->session->has(CartService::SESSION_KEY), 'La clé de session est supprimée.');
    }

    // ---------- getQuantities (nettoyage) ----------

    public function testGetQuantitiesNettoieLesEntreesInvalides(): void
    {
        $p = $this->produit();
        $q = $this->produit();
        $r = $this->produit();
        $this->session->set(CartService::SESSION_KEY, [
            $this->cle($p) => 3,
            'pas-un-uuid' => 2,        // clé non UUID
            $this->cle($q) => '2',     // valeur non entière
            $this->cle($r) => 0,       // valeur < 1
            '018f0000-0000-7000-8000-000000000001' => -4,
        ]);

        self::assertSame([$this->cle($p) => 3], $this->panier->getQuantities());
        self::assertSame([$this->cle($p) => 3], $this->session->get(CartService::SESSION_KEY), 'Le nettoyage est réécrit en session.');
    }

    public function testGetQuantitiesNormaliseUuidEnMajusculesEtPlafonneA99(): void
    {
        $p = $this->produit();
        $this->session->set(CartService::SESSION_KEY, [strtoupper($this->cle($p)) => 500]);

        self::assertSame([$this->cle($p) => 99], $this->panier->getQuantities());
    }

    public function testGetQuantitiesSessionCorrompueNonTableau(): void
    {
        $this->session->set(CartService::SESSION_KEY, 'corrompu');

        self::assertSame([], $this->panier->getQuantities());
    }

    // ---------- getLines ----------

    public function testGetLinesPurgeLesProduitsAbsentsDuDepot(): void
    {
        $present = $this->produit(10);
        $disparu = $this->produit(10, dansCatalogue: false);
        $inactif = $this->produit(10);
        $this->panier->add($present, 2);
        $this->panier->add($disparu, 1);
        $this->panier->add($inactif, 1);
        $inactif->setIsActive(false);

        $lignes = $this->panier->getLines();

        self::assertCount(1, $lignes);
        self::assertSame($present, $lignes[0]->product);
        self::assertSame([$this->cle($present) => 2], $this->session->get(CartService::SESSION_KEY));
    }

    public function testGetLinesRamenesLaQuantiteAuStock(): void
    {
        $p = $this->produit(10);
        $this->panier->add($p, 8);
        $p->decrementStock(6); // stock restant : 4

        $lignes = $this->panier->getLines();

        self::assertSame(4, $lignes[0]->quantity);
        self::assertSame([$this->cle($p) => 4], $this->session->get(CartService::SESSION_KEY));
    }

    public function testGetLinesPurgeUnProduitEnRupture(): void
    {
        $p = $this->produit(2);
        $this->panier->add($p, 2);
        $p->decrementStock(2);

        self::assertSame([], $this->panier->getLines());
        self::assertFalse($this->session->has(CartService::SESSION_KEY));
    }

    public function testGetLinesNInterrogeLeDepotQuUneSeuleFois(): void
    {
        $depot = $this->createMock(ProductRepository::class);
        $a = Fabrique::produit('A', 100, 5, 'a');
        $b = Fabrique::produit('B', 200, 5, 'b');
        $c = Fabrique::produit('C', 300, 5, 'c');
        $depot->expects(self::once())->method('findActiveByUuids')->willReturn([$a, $b, $c]);

        $pile = new RequestStack();
        $requete = new Request();
        $requete->setSession($this->session);
        $pile->push($requete);
        $panier = new CartService($pile, $depot);
        $this->session->set(CartService::SESSION_KEY, [$this->cle($a) => 1, $this->cle($b) => 2, $this->cle($c) => 3]);

        self::assertCount(3, $panier->getLines());
    }

    public function testPanierVideNInterrogePasLeDepot(): void
    {
        $depot = $this->createMock(ProductRepository::class);
        $depot->expects(self::never())->method('findActiveByUuids');

        $pile = new RequestStack();
        $requete = new Request();
        $requete->setSession($this->session);
        $pile->push($requete);
        $panier = new CartService($pile, $depot);

        self::assertSame([], $panier->getLines());
        self::assertSame(0, $panier->count());
        self::assertSame(0, $panier->getSubtotalInCents());
    }

    // ---------- count / sous-total ----------

    public function testCountEstLaSommeDesQuantites(): void
    {
        $this->panier->add($this->produit(), 2);
        $this->panier->add($this->produit(), 3);

        self::assertSame(5, $this->panier->count());
    }

    public function testSousTotalEnCentimesExactEtDeTypeInt(): void
    {
        $this->panier->add($this->produit(10, 1999), 3);   // 5997
        $this->panier->add($this->produit(10, 1), 7);      // 7
        $this->panier->add($this->produit(10, 4990), 1);   // 4990

        $sousTotal = $this->panier->getSubtotalInCents();

        self::assertIsInt($sousTotal);
        self::assertSame(10_994, $sousTotal, 'Aucun arrondi : somme exacte en centimes.');
    }

    public function testMaxForEstLeMinimumEntreStockEt99(): void
    {
        self::assertSame(7, $this->panier->maxFor($this->produit(7)));
        self::assertSame(99, $this->panier->maxFor($this->produit(1000)));
        self::assertSame(0, $this->panier->maxFor($this->produit(0)));
    }

    // ---------- sécurité : aucun prix en session ----------

    public function testAucunPrixNEstStockeEnSession(): void
    {
        $p = $this->produit(10, 123_456);
        $this->panier->add($p, 2);
        $this->panier->getLines();

        $brut = $this->session->all();

        self::assertSame([CartService::SESSION_KEY => [$this->cle($p) => 2]], $brut, 'Seules les paires [uuid => quantité] sont en session.');
        self::assertStringNotContainsString('123456', serialize($brut), 'Le prix ne doit jamais apparaître en session.');
    }
}
