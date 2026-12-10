<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\ProductLevel as L;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\OrderReferenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Attribute\AsFixture;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Story;

/**
 * Données de démo de la boutique de percussions (catalogue, comptes, paniers).
 * Tous les montants sont en centimes (int).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderReferenceGenerator $references,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * Catégories : clé => [nom, description, image placeholder].
     */
    private const CATEGORIES = [
        'acoustiques' => ['Batteries acoustiques', 'Kits complets et fûts seuls en érable, bouleau ou peuplier, pour la scène comme pour le studio.', 'demo-batteries-acoustiques.jpg'],
        'electroniques' => ['Batteries électroniques', 'Kits électroniques à pads maillés : pratique silencieuse, sons variés et connectivité USB/MIDI.', 'demo-batteries-electroniques.jpg'],
        'cymbales' => ['Cymbales', 'Hi-hats, crashs, rides et effets des grandes manufactures, du son brillant au son sombre.', 'demo-cymbales.jpg'],
        'caisses' => ['Caisses claires', 'Caisses claires en bois ou en métal : attaque franche, snares réglables et sensibilité de jeu.', 'demo-caisses-claires.jpg'],
        'mains' => ['Percussions à main', 'Cajóns, djembés, congas, bongos et petites percussions pour jouer sans baguettes.', 'demo-percussions-a-main.jpg'],
        'orchestre' => ['Percussions d\'orchestre et mallets', 'Xylophones, glockenspiels, timbales et claviers à lames pour l\'orchestre et l\'enseignement.', 'demo-percussions-orchestre.jpg'],
        'accessoires' => ['Baguettes et accessoires', 'Baguettes, balais, pédales, sièges, peaux et accastillage pour entretenir et équiper votre kit.', 'demo-baguettes-accessoires.jpg'],
    ];

    /**
     * Produits : [catégorie, marque, nom, description, prix en centimes, stock, niveau, actif].
     */
    private const PRODUCTS = [
        ['acoustiques', 'Pearl', 'Roadshow 5 fûts Initiation', 'Kit complet pour débuter : fûts en peuplier, hardware et cymbales Sabian inclus. Idéal pour un premier apprentissage.', 64900, 12, L::Beginner, true],
        ['acoustiques', 'Tama', 'Imperialstar 5 fûts Hairline Black', 'Kit polyvalent en peuplier avec finition noire hairline et hardware robuste. Livré avec cymbales.', 89900, 6, L::Beginner, true],
        ['acoustiques', 'Yamaha', 'Stage Custom Birch 5 fûts', 'Fûts 100 % bouleau au son chaud et défini, apprécié des batteurs de scène et de studio.', 129900, 4, L::Intermediate, true],
        ['acoustiques', 'Pearl', 'Masters Maple Complete 4 fûts', 'Fûts en érable à la résonance riche, finition laquée de qualité professionnelle.', 249900, 2, L::Advanced, true],
        ['acoustiques', 'Tama', 'Starclassic Walnut/Birch 5 fûts', 'Fûts mixtes noyer et bouleau pour des graves puissants et des aigus précis.', 329900, 0, L::Advanced, true],
        ['electroniques', 'Roland', 'TD-1K Kit compact', 'Batterie électronique compacte avec pads mesh et sons réalistes, parfaite pour s\'entraîner en silence.', 49900, 15, L::Beginner, true],
        ['electroniques', 'Roland', 'TD-17KVX2', 'Kit à pads mesh doubles zones avec moteur de sons TD-17 et Bluetooth audio : une expérience proche de l\'acoustique.', 159900, 5, L::Intermediate, true],
        ['electroniques', 'Yamaha', 'DTX6K3-X', 'Kit électronique à pads TCS dont la sensibilité reproduit le toucher d\'une vraie peau.', 134900, 3, L::Intermediate, true],
        ['electroniques', 'Alesis', 'Nitro Max', 'Kit d\'entrée de gamme avec pads mesh 8 pouces, module de 440 sons et enceinte intégrée.', 39900, 20, L::Beginner, true],
        ['electroniques', 'Roland', 'VAD507 V-Drums Acoustic Design', 'Kit hybride au design acoustique, sensations de jeu et finition haut de gamme.', 439900, 0, L::Advanced, false],
        ['cymbales', 'Zildjian', 'A Custom Crash 17"', 'Crash brillante et rapide en bronze B20, finition brillante aux aigus cristallins.', 31900, 8, L::Intermediate, true],
        ['cymbales', 'Zildjian', 'K Custom Dark Ride 20"', 'Ride sombre et complexe aux harmoniques riches, très appréciée en jazz et en studio.', 42900, 3, L::Advanced, true],
        ['cymbales', 'Sabian', 'B8X Performance Set', 'Pack de cymbales abordable (hi-hats 14", crash 16", ride 20") pour compléter un premier kit.', 29900, 14, L::Beginner, true],
        ['cymbales', 'Sabian', 'HHX Evolution Hi-Hat 14"', 'Hi-hats dynamiques à l\'attaque nette et au pied franc, conçues pour la scène.', 38900, 6, L::Advanced, true],
        ['cymbales', 'Meinl', 'Byzance Extra Dry Medium Ride 21"', 'Ride aux sonorités sèches et complexes, martelée à la main en Turquie.', 41900, 0, L::Advanced, true],
        ['caisses', 'Pearl', 'Sensitone Elite 14x5"', 'Caisse claire en alliage avec timbres Sensitone : réponse précise et puissante.', 39900, 5, L::Intermediate, true],
        ['caisses', 'Tama', 'S.L.P. Black Brass 14x6,5"', 'Caisse claire en laiton noir au son corsé, très ouverte et polyvalente.', 36900, 7, L::Intermediate, true],
        ['caisses', 'Yamaha', 'Recording Custom 14x5,5"', 'Caisse claire en bouleau enregistrée en studio, dotée d\'une attaque pleine et chaude.', 52900, 2, L::Advanced, true],
        ['caisses', 'Mapex', 'Black Panther Velvetone 14x6,5"', 'Caisse claire en érable doublé de laiton, grande dynamique et sensibilité.', 29900, 0, L::Intermediate, false],
        ['mains', 'Schlagwerk', 'Cajón CP 4000 Medium', 'Cajón en bouleau avec snare réglable, son équilibré : l\'instrument idéal pour débuter la percussion à main.', 15900, 18, L::Beginner, true],
        ['mains', 'Meinl', 'Djembé Headliner 12"', 'Djembé en acajou à peau naturelle, son chaud et basses profondes, livré avec une sangle.', 14900, 10, L::Intermediate, true],
        ['mains', 'LP', 'Aspire Congas 10" et 11"', 'Paire de congas en bois avec peaux de buffle, finition et hardware solides.', 52900, 4, L::Intermediate, true],
        ['mains', 'LP', 'Bongos Matador', 'Bongos en bois de chêne avec peaux naturelles et accastillage robuste, une référence abordable.', 11900, 9, L::Beginner, true],
        ['mains', 'Meinl', 'Cajón Slap-Top Jumbo', 'Cajón à large frappe avec table en bouleau, claquement net et basses généreuses.', 21900, 0, L::Intermediate, true],
        ['mains', 'LP', 'Tambourin Cyclops', 'Tambourin à cymbalettes doublées au bruit franc et à la grande projection.', 3900, 25, L::Beginner, true],
        ['orchestre', 'Yamaha', 'Xylophone YX-230R', 'Xylophone de 3 octaves et demie en palissandre synthétique, au son net, destiné à l\'enseignement.', 119900, 2, L::Intermediate, true],
        ['orchestre', 'Adams', 'Glockenspiel Soprano Alto', 'Glockenspiel à lames en aluminium, mallets fournis, parfait pour l\'éveil musical.', 14900, 11, L::Beginner, true],
        ['orchestre', 'Adams', 'Timbale Concert 26"', 'Timbale de concert en cuivre, cuve parabolique et pédale à friction, pour l\'orchestre symphonique.', 189900, 1, L::Advanced, true],
        ['orchestre', 'Pearl', 'Marimba Concert One 5 octaves', 'Marimba de concert à lames en palissandre, résonateurs en aluminium : la référence pour les solistes.', 899900, 0, L::Advanced, false],
        ['orchestre', 'Meinl', 'Triangle Professionnel 6"', 'Triangle en acier à la résonance claire et longue, fourni avec son battant.', 2900, 30, L::Beginner, true],
        ['accessoires', 'Vic Firth', 'Baguettes 5A Hickory (paire)', 'La baguette la plus polyvalente : hickory américain, bois ovale, calibre intermédiaire.', 1490, 60, L::Beginner, true],
        ['accessoires', 'Vic Firth', 'Balais Jazz Telescopic', 'Balais télescopiques à gaine plastique pour des nuances douces et des nappes de jazz.', 2490, 22, L::Intermediate, true],
        ['accessoires', 'Evans', 'Peau G2 Coated 14"', 'Peau double épaisseur sablée au sustain maîtrisé, idéale pour caisses claires et toms.', 2990, 35, L::Beginner, true],
        ['accessoires', 'Pearl', 'Pédale de grosse caisse Eliminator', 'Pédale à chaîne ou courroie, réglage fin de la tension et de la course.', 17900, 8, L::Intermediate, true],
        ['accessoires', 'Roc-N-Soc', 'Siège de batteur Nitro', 'Siège rembourré à hauteur réglable avec assise ronde et confortable pour de longues sessions.', 9900, 0, L::Beginner, true],
        ['accessoires', 'Vic Firth', 'Pad d\'entraînement 12" Heavy Hitter', 'Pad à deux faces pour travailler rudiments et vélocité sans bruit, avec filetage.', 3990, 16, L::Beginner, false],
    ];

    public function build(): void
    {
        $slugger = new AsciiSlugger('fr');

        $categories = [];
        $images = [];
        foreach (self::CATEGORIES as $cle => [$nom, $description, $image]) {
            /** @var Category $category */
            $category = CategoryFactory::createOne([
                'name' => $nom,
                'slug' => strtolower((string) $slugger->slug($nom)),
                'description' => $description,
            ]);
            $categories[$cle] = $category;
            $images[$cle] = $image;
        }

        $produits = [];
        foreach (self::PRODUCTS as [$cle, $marque, $nom, $description, $prix, $stock, $niveau, $actif]) {
            $nomComplet = $marque.' '.$nom;
            /** @var Product $produit */
            $produit = ProductFactory::createOne([
                'category' => $categories[$cle],
                'name' => $nomComplet,
                'slug' => strtolower((string) $slugger->slug($nomComplet)),
                'brand' => $marque,
                'description' => $description,
                'priceInCents' => $prix,
                'stock' => $stock,
                'level' => $niveau,
                'imageFilename' => $images[$cle],
                'isActive' => $actif,
            ]);
            $produits[] = $produit;
        }

        UserFactory::createOne(['email' => 'admin@rhythmika.test', 'firstName' => 'Admin', 'lastName' => 'Rhythmika', 'roles' => ['ROLE_ADMIN']]);
        $client = UserFactory::createOne(['email' => 'client@rhythmika.test', 'firstName' => 'Camille', 'lastName' => 'Durand', 'roles' => ['ROLE_USER']]);
        $autres = UserFactory::createMany(5);

        // Commandes de démo : le statut passe toujours par le workflow « order_process » (jamais de setMarking direct).
        // Les références viennent d'OrderReferenceGenerator : le compteur annuel reste cohérent avec la base.
        $disponibles = array_values(array_filter($produits, static fn (Product $p): bool => $p->isAvailable()));
        // Panier en cours (sans référence, statut « cart »).
        OrderFactory::createOne(['customer' => $client, 'lines' => [[$disponibles[0], 1], [$disponibles[13], 2]]]);
        // Commandes en attente de paiement.
        $this->creerCommande($client, [[$disponibles[2], 1]], ['checkout']);
        $this->creerCommande($autres[0], [[$disponibles[5], 1]], ['checkout']);
        $this->creerCommande($autres[1], [[$disponibles[10], 3], [$disponibles[15], 1], [$disponibles[20], 2]], ['checkout']);
        // Commande annulée.
        $this->creerCommande($autres[2], [[$disponibles[8], 2]], ['checkout', 'cancel']);
    }

    /**
     * Crée une commande avec une référence valide puis lui applique les transitions du workflow.
     *
     * @param list<array{0: Product, 1: int}> $lignes
     * @param list<string>                    $transitions
     */
    private function creerCommande(User $client, array $lignes, array $transitions): Order
    {
        return $this->entityManager->wrapInTransaction(function () use ($client, $lignes, $transitions): Order {
            /** @var Order $order */
            $order = OrderFactory::createOne([
                'customer' => $client,
                'lines' => $lignes,
                'reference' => $this->references->next(),
            ]);
            foreach ($transitions as $transition) {
                $this->orderProcess->apply($order, $transition);
            }
            $this->entityManager->flush();

            return $order;
        });
    }
}
