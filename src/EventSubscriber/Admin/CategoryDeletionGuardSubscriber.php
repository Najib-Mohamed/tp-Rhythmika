<?php

declare(strict_types=1);

namespace App\EventSubscriber\Admin;

use App\Controller\Admin\CategoryCrudController;
use App\Entity\Category;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityDeletedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Refuse proprement (flash + retour à la liste) la suppression d'une catégorie qui contient des produits :
 * la clé étrangère est en RESTRICT et provoquerait sinon une erreur 500.
 */
final class CategoryDeletionGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly RequestStack $requestStack,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [BeforeEntityDeletedEvent::class => 'onBeforeDelete'];
    }

    /**
     * @param BeforeEntityDeletedEvent<object> $event
     */
    public function onBeforeDelete(BeforeEntityDeletedEvent $event): void
    {
        $category = $event->getEntityInstance();
        if (!$category instanceof Category || 0 === $this->products->count(['category' => $category])) {
            return;
        }

        /** @var FlashBagAwareSessionInterface $session */
        $session = $this->requestStack->getSession();
        $session->getFlashBag()->add('danger', \sprintf(
            'La catégorie « %s » contient des produits : déplacez-les ou supprimez-les avant de la supprimer.',
            $category->getName(),
        ));

        $url = $this->adminUrlGenerator->unsetAll()
            ->setController(CategoryCrudController::class)
            ->setAction(Action::INDEX)
            ->generateUrl();
        $event->setResponse(new RedirectResponse($url));
    }
}
