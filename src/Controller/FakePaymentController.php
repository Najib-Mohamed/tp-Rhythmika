<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\PaymentException;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Security\Voter\OrderVoter;
use App\Service\PaymentService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Passerelle bancaire simulée (mode sandbox) : trois scénarios, aucune donnée bancaire collectée.
 */
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly RateLimiterFactoryInterface $paymentLimiter,
    ) {
    }

    #[Route('/paiement/{id}', name: 'app_payment', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function show(#[MapEntity] Order $order): Response
    {
        $this->ensureFakeGateway();
        if (null !== $redirect = $this->redirectIfNotPayable($order)) {
            return $redirect;
        }

        return $this->render('payment/fake.html.twig', ['order' => $order]);
    }

    #[Route('/paiement/{id}/{outcome}', name: 'app_payment_process', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function process(Request $request, #[MapEntity] Order $order, PaymentOutcome $outcome, PaymentService $payment): Response
    {
        $this->ensureFakeGateway();
        if (null !== $redirect = $this->redirectIfNotPayable($order)) {
            return $redirect;
        }

        // Limite de débit par utilisateur, uniquement sur les soumissions (l'affichage n'est pas compté).
        $limit = $this->paymentLimiter->create($this->getUser()?->getUserIdentifier() ?? (string) $request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            $this->addFlash('warning', 'Trop de tentatives de paiement : patientez quelques instants avant de réessayer.');

            return $this->redirectToRoute('app_payment', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
        }

        // Vérification explicite : #[IsCsrfTokenValid] redirigerait vers /connexion.
        if (!$this->isCsrfTokenValid(self::csrfTokenId($order, $outcome), $request->getPayload()->getString('_csrf_token'))) {
            $this->addFlash('warning', 'Votre session a expiré, merci de relancer le paiement.');

            return $this->redirectToRoute('app_payment', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
        }

        try {
            $payment->handle($order, $outcome);
        } catch (PaymentException $e) {
            $this->addFlash('error', $e->getMessage());

            // Commande obsolète (produit désactivé, prix modifié) : retour au panier, qui recréera la commande.
            return $e->isBackToCart()
                ? $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER)
                : $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
        }

        return match ($outcome) {
            PaymentOutcome::Success => $this->redirectToRoute('app_order_confirmation', ['id' => $order->getId()], Response::HTTP_SEE_OTHER),
            PaymentOutcome::Failure => $this->failure($order),
            PaymentOutcome::Abandoned => $this->abandoned(),
        };
    }

    /**
     * Les routes factices n'existent que si la passerelle active est la passerelle factice.
     */
    private function ensureFakeGateway(): void
    {
        if (!$this->gateway instanceof FakePaymentGateway) {
            throw $this->createNotFoundException();
        }
    }

    public static function csrfTokenId(Order $order, PaymentOutcome $outcome): string
    {
        return \sprintf('payment_%s_%s', $outcome->value, $order->getId()->toRfc4122());
    }

    /**
     * Commande non payable (déjà payée, annulée...) : retour au récapitulatif ; sinon le paiement exige d'être le propriétaire.
     */
    private function redirectIfNotPayable(Order $order): ?Response
    {
        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            $this->addFlash('warning', 'Cette commande n\'est plus en attente de paiement.');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
        }
        $this->denyAccessUnlessGranted(OrderVoter::PAY, $order);

        return null;
    }

    private function failure(Order $order): Response
    {
        $this->addFlash('error', 'Paiement refusé : fonds insuffisants. Votre commande reste en attente, vous pouvez réessayer.');

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
    }

    private function abandoned(): Response
    {
        $this->addFlash('warning', 'Paiement abandonné : la commande a été annulée, votre panier est conservé.');

        return $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER);
    }
}
