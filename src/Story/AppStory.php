<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\DemoCatalogLoader;
use App\Service\OrderReferenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo de la boutique de percussions (catalogue via DemoCatalogLoader, comptes, paniers).
 * Tous les montants sont en centimes (int).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderReferenceGenerator $references,
        private readonly DemoCatalogLoader $catalog,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    public function build(): void
    {
        // Catalogue partagé avec la commande de production `app:load-demo-catalog` (config/demo-catalog.json).
        $produits = $this->catalog->load();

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
