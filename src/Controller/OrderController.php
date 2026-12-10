<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\CheckoutException;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\OrderVoter;
use App\Service\CheckoutService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class OrderController extends AbstractController
{
    #[Route('/commande', name: 'app_checkout', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function checkout(Request $request, #[CurrentUser] User $user, CheckoutService $checkout): Response
    {
        // Vérification explicite : #[IsCsrfTokenValid] lève une AuthenticationException (redirection vers /connexion).
        if (!$this->isCsrfTokenValid('checkout', $request->getPayload()->getString('_csrf_token'))) {
            $this->addFlash('warning', 'Votre session a expiré, merci de valider à nouveau votre commande.');

            return $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $order = $checkout->placeOrder($user);
        } catch (CheckoutException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('app_cart', [], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/commande/{id}', name: 'app_order_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function show(#[MapEntity] Order $order, PaymentGatewayInterface $gateway): Response
    {
        $paymentUrl = $this->isGranted(OrderVoter::PAY, $order) ? $gateway->initiate($order) : null;

        return $this->render('order/show.html.twig', ['order' => $order, 'paymentUrl' => $paymentUrl]);
    }

    #[Route('/commande/{id}/confirmation', name: 'app_order_confirmation', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function confirmation(#[MapEntity] Order $order): Response
    {
        if (OrderStatus::Paid !== $order->getStatus()) {
            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('order/confirmation.html.twig', ['order' => $order]);
    }
}
