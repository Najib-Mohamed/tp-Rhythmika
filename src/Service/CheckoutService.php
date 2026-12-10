<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CartLine;
use App\Entity\Order;
use App\Entity\User;
use App\Exception\CheckoutException;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier en commande « en attente de paiement » (snapshot des lignes, référence, workflow).
 * Le panier n'est pas vidé ici : il l'est après un paiement réussi (étape 10).
 */
final class CheckoutService
{
    public function __construct(
        private readonly CartService $cart,
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderRepository $orders,
        private readonly OrderReferenceGenerator $references,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @throws CheckoutException
     */
    public function placeOrder(User $customer): Order
    {
        $requested = $this->cart->getQuantities();
        if ([] === $requested) {
            throw CheckoutException::emptyCart();
        }

        $lines = $this->cart->getLines();
        $effective = [];
        foreach ($lines as $line) {
            $effective[$line->product->getId()->toRfc4122()] = $line->quantity;
        }
        if ($effective !== $requested) {
            throw CheckoutException::cartChanged();
        }
        if ([] === $lines) {
            throw CheckoutException::emptyCart();
        }

        return $this->entityManager->wrapInTransaction(function () use ($customer, $lines): Order {
            // Relecture verrouillée : une commande payée entre-temps n'est plus « pending_payment » et n'est donc jamais annulée.
            foreach ($this->orders->findPendingPaymentForUpdate($customer) as $pending) {
                if ($this->matches($pending, $lines)) {
                    return $pending;
                }
                $this->orderProcess->apply($pending, 'cancel', ['reason' => 'superseded']);
            }

            $order = new Order($customer);
            $order->assignReference($this->references->next());
            foreach ($lines as $line) {
                $order->addItem($line->product, $line->quantity);
            }
            $this->orderProcess->apply($order, 'checkout');
            $this->entityManager->persist($order);

            return $order;
        });
    }

    /**
     * @param list<CartLine> $lines
     */
    private function matches(Order $order, array $lines): bool
    {
        if ($order->getItems()->count() !== \count($lines)) {
            return false;
        }

        foreach ($lines as $line) {
            $found = false;
            foreach ($order->getItems() as $item) {
                if (
                    $item->getProduct()?->getId()->equals($line->product->getId())
                    && $item->getQuantity() === $line->quantity
                    && $item->getUnitPriceInCents() === $line->unitPriceInCents
                ) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }

        return true;
    }
}
