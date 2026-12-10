<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Exception\EmailAlreadyUsedException;
use App\Form\RegistrationFormType;
use App\Service\UserRegistration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, UserRegistration $registration, Security $security, RateLimiterFactoryInterface $registrationLimiter): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_home');
        }

        $form = $this->createForm(RegistrationFormType::class, new RegistrationData());

        // Limite de débit sur les soumissions uniquement (l'affichage du formulaire n'est pas compté).
        if ($request->isMethod('POST') && !$registrationLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            $form->addError(new FormError('Trop d\'inscriptions depuis votre connexion. Veuillez réessayer plus tard.'));

            return $this->render('registration/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $registration->register($form->getData());
            } catch (EmailAlreadyUsedException) {
                $form->get('email')->addError(new FormError('Cette adresse e-mail est déjà utilisée.'));

                return $this->render('registration/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $security->login($user, firewallName: 'main');
            $this->addFlash('success', 'Votre compte a bien été créé. Bienvenue chez Rhythmika !');

            return $this->redirectToRoute('app_home');
        }

        return $this->render('registration/register.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
