<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée une commande au statut « panier ». Le statut ne se modifie jamais ici :
 * il passera par le workflow « order_process ».
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'customer' => UserFactory::new(),
            // Liste de [Product, quantité]
            'lines' => [],
            // Référence lisible (RHY-AAAA-NNNNNN) ou null ; à générer via OrderReferenceGenerator pour garder le compteur cohérent.
            'reference' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Order {
            $order = new Order($attributes['customer']);
            if (null !== $attributes['reference']) {
                $order->assignReference((string) $attributes['reference']);
            }
            foreach ($attributes['lines'] as [$product, $quantity]) {
                $order->addItem($product, $quantity);
            }

            return $order;
        });
    }
}
