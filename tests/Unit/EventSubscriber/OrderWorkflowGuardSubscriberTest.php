<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Order;
use App\Tests\Unit\Entity\Fabrique;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Transition;
use App\EventSubscriber\OrderWorkflowGuardSubscriber;

final class OrderWorkflowGuardSubscriberTest extends TestCase
{
    public function testUneCommandeVideEtSansReferenceEstBloquee(): void
    {
        $event = new GuardEvent(new Order(Fabrique::utilisateur()), new Marking(['cart' => 1]), new Transition('checkout', 'cart', 'pending_payment'));

        (new OrderWorkflowGuardSubscriber())->onGuardCheckout($event);

        $codes = array_map(static fn ($b): string => $b->getCode(), iterator_to_array($event->getTransitionBlockerList()));
        self::assertEqualsCanonicalizing(['order_empty', 'order_zero_total', 'order_without_reference'], $codes);
    }

    public function testUneCommandeCompleteNEstPasBloquee(): void
    {
        $order = new Order(Fabrique::utilisateur());
        $order->assignReference('RHY-2026-000001');
        $order->addItem(Fabrique::produit('A', 1000), 1);
        $event = new GuardEvent($order, new Marking(['cart' => 1]), new Transition('checkout', 'cart', 'pending_payment'));

        (new OrderWorkflowGuardSubscriber())->onGuardCheckout($event);

        self::assertFalse($event->isBlocked());
    }
}
