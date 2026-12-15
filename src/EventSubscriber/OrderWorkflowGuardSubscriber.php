<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Gardes du workflow « order_process » (transitions checkout, pay et cancel).
 */
final class OrderWorkflowGuardSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.guard.checkout' => 'onGuardCheckout',
            'workflow.order_process.guard.pay' => 'onGuardPay',
            'workflow.order_process.guard.cancel' => 'onGuardCancel',
        ];
    }

    public function onGuardCheckout(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        if ($order->getItems()->isEmpty()) {
            $event->addTransitionBlocker(new TransitionBlocker('La commande ne contient aucun article.', 'order_empty'));
        }
        if ($order->getTotalInCents() <= 0) {
            $event->addTransitionBlocker(new TransitionBlocker('Le total de la commande doit être supérieur à zéro.', 'order_zero_total'));
        }
        if (null === $order->getReference()) {
            $event->addTransitionBlocker(new TransitionBlocker('La commande n\'a pas de référence.', 'order_without_reference'));
        }
    }

    /**
     * Défense en profondeur : une commande déjà payée ne peut jamais être annulée (mise à jour perdue checkout/paiement).
     */
    public function onGuardCancel(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order && null !== $order->getPaidAt()) {
            $event->addTransitionBlocker(new TransitionBlocker('Une commande déjà payée ne peut pas être annulée.', 'order_already_paid'));
        }
    }

    /**
     * Le paiement n'est possible que si chaque produit existe encore, est toujours actif, a conservé son prix
     * (celui de la ligne de commande) et dispose d'un stock suffisant.
     * Les produits doivent avoir été verrouillés et rafraîchis avant l'appel (voir PaymentService).
     */
    public function onGuardPay(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                $event->addTransitionBlocker(new TransitionBlocker(\sprintf('« %s » n\'est plus disponible.', $item->getProductName()), 'product_removed'));
            } elseif (!$product->isActive()) {
                $event->addTransitionBlocker(new TransitionBlocker(\sprintf('« %s » n\'est plus disponible à la vente : retournez au panier pour mettre à jour votre commande.', $item->getProductName()), 'product_inactive'));
            } elseif ($product->getPriceInCents() !== $item->getUnitPriceInCents()) {
                $event->addTransitionBlocker(new TransitionBlocker(\sprintf('Le prix de « %s » a changé : retournez au panier pour mettre à jour votre commande.', $item->getProductName()), 'price_changed'));
            } elseif ($product->getStock() < $item->getQuantity()) {
                $event->addTransitionBlocker(new TransitionBlocker(\sprintf('Stock insuffisant pour « %s » : le paiement n\'a pas été effectué.', $item->getProductName()), 'insufficient_stock'));
            }
        }
    }
}
