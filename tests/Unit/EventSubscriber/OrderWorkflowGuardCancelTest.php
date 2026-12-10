<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\EventSubscriber\OrderWorkflowGuardSubscriber;
use App\Tests\Unit\Entity\Fabrique;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class OrderWorkflowGuardCancelTest extends TestCase
{
    private function evenement(Order $commande): GuardEvent
    {
        $commande->setMarking(OrderStatus::PendingPayment);
        $event = new GuardEvent($commande, new Marking(['pending_payment' => 1]), new Transition('cancel', 'pending_payment', 'cancelled'));
        (new OrderWorkflowGuardSubscriber())->onGuardCancel($event);

        return $event;
    }

    public function testUneCommandeSansPaiementPeutEtreAnnulee(): void
    {
        self::assertFalse($this->evenement(new Order(Fabrique::utilisateur()))->isBlocked());
    }

    public function testUneCommandeDejaPayeeNePeutPasEtreAnnulee(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $commande->setMarking(OrderStatus::PendingPayment);
        $commande->recordPayment('FAKE-0123456789ABCDEF', new \DateTimeImmutable());

        $event = $this->evenement($commande);

        self::assertTrue($event->isBlocked());
        $codes = array_map(static fn ($b): string => $b->getCode(), iterator_to_array($event->getTransitionBlockerList()));
        self::assertSame(['order_already_paid'], $codes);
    }
}
