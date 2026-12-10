<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Passerelle factice : renvoie vers la page de simulation interne, aucune donnée bancaire n'est collectée.
 */
#[AsAlias(PaymentGatewayInterface::class)]
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function initiate(Order $order): string
    {
        return $this->urlGenerator->generate('app_payment', ['id' => $order->getId()]);
    }

    public function capture(Order $order): string
    {
        return 'FAKE-'.strtoupper(bin2hex(random_bytes(8)));
    }
}
