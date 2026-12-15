<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\PaymentException;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Repository\ProductRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique le résultat d'un paiement à une commande, uniquement via le workflow « order_process ».
 */
final class PaymentService
{
    /** Codes de blocage dont le message (français) peut être montré à l'utilisateur. */
    private const USER_FACING_BLOCKERS = ['insufficient_stock', 'product_removed', 'order_already_paid', 'product_inactive', 'price_changed'];

    /** Codes de blocage pour lesquels l'utilisateur doit repasser par le panier (commande obsolète). */
    private const BACK_TO_CART_BLOCKERS = ['product_inactive', 'price_changed'];

    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $products,
        private readonly CartService $cart,
        private readonly OrderConfirmationMailer $confirmations,
        private readonly LoggerInterface $logger,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @throws PaymentException
     */
    public function handle(Order $order, PaymentOutcome $outcome): void
    {
        match ($outcome) {
            PaymentOutcome::Success => $this->pay($order),
            PaymentOutcome::Failure => $this->logger->info('Paiement refusé (simulation) pour la commande {reference}.', ['reference' => $order->getReference()]),
            PaymentOutcome::Abandoned => $this->abandon($order),
        };
    }

    /**
     * Paiement réussi : verrous, transition « pay » (garde de stock, enregistrement, décrément, email), puis vidage du panier.
     *
     * @throws PaymentException si la transition est refusée (statut, stock insuffisant)
     */
    private function pay(Order $order): void
    {
        $reference = $this->gateway->capture($order);

        try {
            $this->entityManager->wrapInTransaction(function () use ($order, $reference): void {
                // Verrou sur la commande (évite un double paiement concurrent), puis sur les produits triés par id (évite les interblocages).
                $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
                if (OrderStatus::PendingPayment !== $order->getStatus()) {
                    throw PaymentException::notPayable();
                }

                $productIds = [];
                foreach ($order->getItems() as $item) {
                    if (null !== $item->getProduct()) {
                        $productIds[] = $item->getProduct()->getId();
                    }
                }
                $this->products->lockByIds($productIds);

                $blockers = $this->orderProcess->buildTransitionBlockerList($order, 'pay');
                foreach ($blockers as $blocker) {
                    // Seuls nos gardes (messages français) sont affichés ; tout autre blocage reçoit un message générique.
                    throw \in_array($blocker->getCode(), self::USER_FACING_BLOCKERS, true) ? new PaymentException($blocker->getMessage(), \in_array($blocker->getCode(), self::BACK_TO_CART_BLOCKERS, true)) : PaymentException::blocked();
                }

                $this->orderProcess->apply($order, 'pay', ['payment_reference' => $reference]);
            });
        } catch (\Throwable $e) {
            // Transaction annulée : aucun email ne doit partir.
            $this->confirmations->reset();

            throw $e;
        }

        // Après le COMMIT : vidage du panier puis envoi de l'email (hors verrous).
        $this->cart->clear();
        $this->confirmations->flushPending();
    }

    /**
     * @throws PaymentException
     */
    private function abandon(Order $order): void
    {
        $this->entityManager->wrapInTransaction(function () use ($order): void {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (!$this->orderProcess->can($order, 'cancel')) {
                throw PaymentException::notPayable();
            }
            $this->orderProcess->apply($order, 'cancel', ['reason' => 'abandoned']);
        });
    }
}
