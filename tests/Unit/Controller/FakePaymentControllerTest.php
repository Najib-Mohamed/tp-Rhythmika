<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Controller\FakePaymentController;
use App\Entity\Order;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Service\PaymentService;
use App\Tests\Unit\Entity\Fabrique;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class FakePaymentControllerTest extends TestCase
{
    private function controleurAvecPasserelleReelle(): FakePaymentController
    {
        return new FakePaymentController($this->createStub(PaymentGatewayInterface::class), $this->createStub(RateLimiterFactoryInterface::class));
    }

    public function testLaPageFactiveEstIntrouvableSiLaPasserelleActiveNEstPasFactice(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controleurAvecPasserelleReelle()->show(new Order(Fabrique::utilisateur()));
    }

    public function testLeTraitementFactifEstIntrouvableSiLaPasserelleActiveNEstPasFactice(): void
    {
        // Service final : instance sans constructeur ; toute utilisation ferait échouer le test (propriétés non initialisées).
        $paiement = new \ReflectionClass(PaymentService::class)->newInstanceWithoutConstructor();

        $this->expectException(NotFoundHttpException::class);

        $this->controleurAvecPasserelleReelle()->process(new Request(), new Order(Fabrique::utilisateur()), PaymentOutcome::Success, $paiement);
    }
}
