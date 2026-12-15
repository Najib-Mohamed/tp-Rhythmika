<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion des comptes clients. Pas de création ni de suppression ; le mot de passe n'est jamais affiché.
 * ROLE_USER est implicite (User::getRoles()) : seul ROLE_ADMIN est proposé.
 *
 * @extends AbstractCrudController<User>
 */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly LoggerInterface $adminLogger,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email', 'firstName', 'lastName']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE);
    }

    /**
     * Un administrateur ne peut pas retirer son propre ROLE_ADMIN : le rôle est rétabli et un message est affiché.
     * Les autres comptes peuvent être promus ou rétrogradés.
     */
    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        // Rôles persistés avant la modification, pour le journal d'audit.
        $rolesAvant = $entityInstance instanceof User
            ? ($entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance)['roles'] ?? [])
            : [];

        $courant = $this->security->getUser();
        if ($entityInstance instanceof User
            && $courant instanceof User
            && $courant->getId()->equals($entityInstance->getId())
            && !\in_array('ROLE_ADMIN', $entityInstance->getRoles(), true)
        ) {
            $entityInstance->setRoles(['ROLE_ADMIN']);
            /** @var FlashBagAwareSessionInterface $session */
            $session = $this->requestStack->getSession();
            $session->getFlashBag()->add('warning', 'Vous ne pouvez pas retirer votre propre rôle administrateur : il a été conservé.');
        }

        parent::updateEntity($entityManager, $entityInstance);

        if ($entityInstance instanceof User) {
            $rolesApres = $entityInstance->getRoles();
            // getRoles() ajoute ROLE_USER : on compare les rôles effectifs.
            $avant = array_values(array_unique([...(\is_array($rolesAvant) ? $rolesAvant : []), 'ROLE_USER']));
            sort($avant);
            $apres = $rolesApres;
            sort($apres);
            if ($avant !== $apres) {
                $this->adminLogger->info('Rôles d\'un utilisateur modifiés depuis le back-office.', [
                    'admin' => $courant instanceof User ? $courant->getUserIdentifier() : null,
                    'cible' => $entityInstance->getUserIdentifier(),
                    'cible_id' => $entityInstance->getId()->toRfc4122(),
                    'roles_avant' => $avant,
                    'roles_apres' => $apres,
                    'action' => \in_array('ROLE_ADMIN', $apres, true) ? 'promotion' : 'retrogradation',
                ]);
            }
        }
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')->hideOnForm();
        yield EmailField::new('email', 'E-mail')->hideOnForm();
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield ChoiceField::new('roles', 'Rôles')
            ->allowMultipleChoices()
            ->setChoices(['Administrateur' => 'ROLE_ADMIN'])
            ->renderAsBadges();
        yield DateTimeField::new('createdAt', 'Inscrit le')->hideOnForm();
        yield DateTimeField::new('updatedAt', 'Modifié le')->hideOnForm();
    }
}
