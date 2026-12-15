<?php

declare(strict_types=1);

namespace App\EventSubscriber\Admin;

use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Convertit un conflit de verrou optimiste (Product::$version) survenu dans le back-office en message clair :
 * flash + retour sur la même page rechargée (au lieu d'une erreur 500).
 */
final class AdminOptimisticLockSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onException'];
    }

    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/admin') || !$this->isOptimisticLock($event->getThrowable())) {
            return;
        }

        /** @var FlashBagAwareSessionInterface $session */
        $session = $this->requestStack->getSession();
        $session->getFlashBag()->add('danger', 'Le produit a été modifié entre-temps, rechargez la page.');
        // L'URL du formulaire d'édition (POST) est celle de la page : un GET dessus recharge les données à jour.
        $event->setResponse(new RedirectResponse($request->getUri(), Response::HTTP_SEE_OTHER));
    }

    private function isOptimisticLock(\Throwable $e): bool
    {
        for ($current = $e; null !== $current; $current = $current->getPrevious()) {
            if ($current instanceof OptimisticLockException) {
                return true;
            }
        }

        return false;
    }
}
