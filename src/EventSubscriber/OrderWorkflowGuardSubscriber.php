<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Gardes du workflow « order_process » (transition checkout).
 */
final class OrderWorkflowGuardSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.guard.checkout' => 'onGuardCheckout'];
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
}
