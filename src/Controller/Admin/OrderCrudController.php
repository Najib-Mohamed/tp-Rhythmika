<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Service\Admin\OrderAdminTransitioner;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Commandes : lecture seule. Le statut n'est jamais éditable : seules les transitions « ship », « cancel » et
 * « refund » du workflow « order_process » sont proposées (jamais « checkout » ni « pay »), en POST avec jeton CSRF,
 * via OrderAdminTransitioner.
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
final class OrderCrudController extends AbstractCrudController
{
    private const TRANSITION_TEMPLATE = 'admin/order/transition_action.html.twig';

    public function __construct(
        private readonly OrderAdminTransitioner $transitioner,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('commande')
            ->setEntityLabelInPlural('Commandes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['reference', 'paymentReference']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);

        foreach (['ship' => 'expedier', 'cancel' => 'annuler', 'refund' => 'rembourser'] as $transition => $methode) {
            $actions->add(
                Crud::PAGE_DETAIL,
                Action::new($transition, $this->transitioner->label($transition))
                    ->linkToCrudAction($methode)
                    ->setTemplatePath(self::TRANSITION_TEMPLATE)
                    ->displayIf(fn (Order $order): bool => $this->transitioner->canApply($order, $transition)),
            );
        }

        return $actions;
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute('/{entityId}/expedier', name: 'expedier', options: ['methods' => ['POST']])]
    public function expedier(AdminContext $context): Response
    {
        return $this->executer($context, 'ship');
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute('/{entityId}/annuler', name: 'annuler', options: ['methods' => ['POST']])]
    public function annuler(AdminContext $context): Response
    {
        return $this->executer($context, 'cancel');
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute('/{entityId}/rembourser', name: 'rembourser', options: ['methods' => ['POST']])]
    public function rembourser(AdminContext $context): Response
    {
        return $this->executer($context, 'refund');
    }

    /**
     * Vérifie le jeton CSRF puis délègue au service ; revient toujours sur le détail de la commande.
     *
     * @param AdminContext<Order> $context
     */
    private function executer(AdminContext $context, string $transition): Response
    {
        /** @var Order $order */
        $order = $context->getEntity()->getInstance();
        $jeton = (string) $context->getRequest()->request->get('_token');

        if (!$this->isCsrfTokenValid('admin_order_'.$transition.'_'.$order->getId()->toRfc4122(), $jeton)) {
            $this->addFlash('danger', 'Jeton de sécurité invalide : l\'action n\'a pas été exécutée.');
        } else {
            try {
                $this->transitioner->apply($order, $transition);
                $this->addFlash('success', \sprintf('Commande %s : « %s » effectué.', $order->getReference(), $this->transitioner->label($transition)));
            } catch (OrderTransitionException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirect(
            $this->adminUrlGenerator->unsetAll()
                ->setController(self::class)
                ->setAction(Action::DETAIL)
                ->setEntityId($order->getId()->toRfc4122())
                ->generateUrl(),
        );
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status', 'Statut')->setChoices(self::statutsPourFiltre()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')->hideOnForm();
        yield TextField::new('reference', 'Référence')->hideOnForm();
        yield TextField::new('customer.email', 'Client')->hideOnForm();
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(self::statutsPourAffichage())
            ->renderAsBadges()
            ->hideOnForm();
        yield MoneyField::new('totalInCents', 'Total')->setCurrency('EUR')->setStoredAsCents(true)->hideOnForm();
        yield DateTimeField::new('paidAt', 'Payée le')->hideOnForm();
        yield TextField::new('paymentReference', 'Référence de paiement')->hideOnIndex()->hideOnForm();
        yield DateTimeField::new('createdAt', 'Créée le')->hideOnForm();
        yield Field::new('items', 'Lignes')
            ->onlyOnDetail()
            ->setTemplatePath('admin/order/items_field.html.twig');
    }

    /**
     * @return array<string, OrderStatus> libellé => case
     */
    private static function statutsPourAffichage(): array
    {
        $choix = [];
        foreach (OrderStatus::cases() as $statut) {
            $choix[$statut->label()] = $statut;
        }

        return $choix;
    }

    /**
     * @return array<string, string> libellé => valeur de stockage (pour le filtre)
     */
    private static function statutsPourFiltre(): array
    {
        $choix = [];
        foreach (OrderStatus::cases() as $statut) {
            $choix[$statut->label()] = $statut->value;
        }

        return $choix;
    }
}
