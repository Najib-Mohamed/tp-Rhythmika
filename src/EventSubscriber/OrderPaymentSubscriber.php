<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Service\OrderConfirmationMailer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\Event;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Effets de la transition « pay » : enregistrement du paiement, décrément des stocks, mise en file de l'email de confirmation.
 */
final class OrderPaymentSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly OrderConfirmationMailer $confirmations,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.transition.pay' => 'onTransitionPay',
            'workflow.order_process.completed.pay' => 'onCompletedPay',
        ];
    }

    public function onTransitionPay(TransitionEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        $reference = $event->getContext()['payment_reference'] ?? null;
        if (!\is_string($reference) || '' === $reference) {
            throw new \LogicException('La référence de transaction est obligatoire pour la transition « pay ».');
        }

        $order->recordPayment($reference, new \DateTimeImmutable());
    }

    public function onCompletedPay(Event $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            $item->getProduct()?->decrementStock($item->getQuantity());
        }

        // L'email part après le COMMIT (PaymentService::flushPending), pas dans la transaction.
        $this->confirmations->enqueue($order);
    }
}
