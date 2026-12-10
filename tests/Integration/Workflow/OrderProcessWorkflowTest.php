<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\Debug\TraceableWorkflow;
use Symfony\Component\Workflow\StateMachine;

final class OrderProcessWorkflowTest extends IntegrationTestCase
{
    /**
     * Commande complète (référence + ligne) au statut « panier ».
     */
    private function commandeComplete(): Order
    {
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 1999, 'stock' => 10]);

        return OrderFactory::createOne(['reference' => 'RHY-2026-000001', 'lines' => [[$produit, 2]]]);
    }

    /**
     * Amène une commande au statut voulu en n'utilisant que le workflow.
     *
     * @param list<string> $chemin
     */
    private function amenerA(Order $commande, array $chemin): Order
    {
        foreach ($chemin as $transition) {
            // La transition « pay » exige la référence de transaction (fournie par PaymentService en production).
            $contexte = 'pay' === $transition ? ['payment_reference' => 'FAKE-TEST'] : [];
            $this->workflow()->apply($commande, $transition, $contexte);
        }

        return $commande;
    }

    public function testLeWorkflowEstUneMachineAEtats(): void
    {
        $workflow = $this->workflow();
        // En mode debug, le workflow est enveloppé dans un TraceableWorkflow : on retrouve l'instance réelle.
        if ($workflow instanceof TraceableWorkflow) {
            $workflow = (new \ReflectionProperty($workflow, 'workflow'))->getValue($workflow);
        }

        self::assertInstanceOf(StateMachine::class, $workflow, 'order_process doit être une state_machine.');
        self::assertFalse(static::getContainer()->has('workflow.order_process'), 'Aucun workflow « classique » ne doit exister.');
    }

    public function testLesPlacesCorrespondentExactementAuxStatuts(): void
    {
        $places = array_keys($this->workflow()->getDefinition()->getPlaces());
        $statuts = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());

        self::assertEqualsCanonicalizing($statuts, $places, 'Les places du workflow doivent être exactement les valeurs de OrderStatus.');
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: OrderStatus, 2: list<string>}>
     */
    public static function matriceDesTransitions(): iterable
    {
        yield 'cart' => [[], OrderStatus::Cart, ['cancel', 'checkout']];
        yield 'pending_payment' => [['checkout'], OrderStatus::PendingPayment, ['cancel', 'pay']];
        yield 'paid' => [['checkout', 'pay'], OrderStatus::Paid, ['refund', 'ship']];
        yield 'shipped' => [['checkout', 'pay', 'ship'], OrderStatus::Shipped, ['refund']];
        yield 'cancelled' => [['cancel'], OrderStatus::Cancelled, []];
        yield 'refunded' => [['checkout', 'pay', 'refund'], OrderStatus::Refunded, []];
    }

    /**
     * @param list<string> $chemin
     * @param list<string> $attendues
     */
    #[DataProvider('matriceDesTransitions')]
    public function testTransitionsPossiblesParStatut(array $chemin, OrderStatus $statut, array $attendues): void
    {
        $commande = $this->amenerA($this->commandeComplete(), $chemin);

        self::assertSame($statut, $commande->getStatus());
        self::assertSame($attendues, $this->transitionsPossibles($commande), \sprintf('Transitions possibles au statut %s.', $statut->value));
    }

    public function testPayExigeUneReferenceDeTransaction(): void
    {
        $commande = $this->amenerA($this->commandeComplete(), ['checkout']);

        try {
            $this->workflow()->apply($commande, 'pay');
            self::fail('La transition « pay » sans référence de transaction doit être refusée.');
        } catch (\LogicException) {
            self::assertNull($commande->getPaidAt(), 'Aucun paiement ne doit être enregistré.');
        }
    }

    public function testPayEnregistreLePaiementEtDecrementeLeStock(): void
    {
        $commande = $this->amenerA($this->commandeComplete(), ['checkout', 'pay']);

        self::assertSame('FAKE-TEST', $commande->getPaymentReference());
        self::assertNotNull($commande->getPaidAt());
        self::assertSame(8, $commande->getItems()->first()->getProduct()->getStock(), 'Stock 10 - quantité 2.');
    }

    public function testCheckoutMetLeStatutEnAttenteDePaiement(): void
    {
        $commande = $this->commandeComplete();

        $this->workflow()->apply($commande, 'checkout');

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
    }

    public function testCheckoutSurUneCommandeVideEstRefuse(): void
    {
        $commande = OrderFactory::createOne(['reference' => 'RHY-2026-000002']);

        try {
            $this->workflow()->apply($commande, 'checkout');
            self::fail('Un checkout sur une commande vide doit lever NotEnabledTransitionException.');
        } catch (NotEnabledTransitionException $e) {
            self::assertSame(OrderStatus::Cart, $commande->getStatus(), 'Le statut ne doit pas changer.');
            $codes = array_map(static fn ($b): string => $b->getCode(), iterator_to_array($e->getTransitionBlockerList()));
            self::assertContains('order_empty', $codes);
        }
    }

    public function testUneTransitionInterditeLeveUneException(): void
    {
        $commande = $this->commandeComplete();

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow()->apply($commande, 'ship');
    }

    public function testWorkflowDumpAfficheLesSixEtats(): void
    {
        $application = new Application(self::$kernel);
        $testeur = new CommandTester($application->find('workflow:dump'));

        $code = $testeur->execute(['name' => 'order_process']);
        $sortie = $testeur->getDisplay();

        self::assertSame(0, $code, 'workflow:dump doit réussir.');
        foreach (OrderStatus::cases() as $statut) {
            self::assertStringContainsString($statut->value, $sortie, \sprintf('Le dump doit contenir l\'état %s.', $statut->value));
        }
    }
}
