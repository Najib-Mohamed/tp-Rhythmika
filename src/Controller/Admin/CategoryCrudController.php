<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * CRUD des catégories (type d'instrument).
 *
 * @extends AbstractCrudController<Category>
 */
#[IsGranted('ROLE_ADMIN')]
final class CategoryCrudController extends AbstractCrudController
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('catégorie')
            ->setEntityLabelInPlural('Catégories')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'slug']);
    }

    /**
     * La suppression n'est proposée que pour une catégorie vide (clé étrangère en RESTRICT).
     * Le refus côté serveur est assuré par CategoryDeletionGuardSubscriber.
     */
    public function configureActions(Actions $actions): Actions
    {
        $siVide = fn (Action $action): Action => $action->displayIf(
            fn (Category $categorie): bool => 0 === $this->products->count(['category' => $categorie]),
        );

        return $actions
            ->update(Crud::PAGE_INDEX, Action::DELETE, $siVide)
            ->update(Crud::PAGE_DETAIL, Action::DELETE, $siVide);
    }

    /**
     * Sécurité supplémentaire : ne jamais laisser la base lever une violation de clé étrangère.
     */
    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof Category && $this->products->count(['category' => $entityInstance]) > 0) {
            throw $this->createAccessDeniedException('Une catégorie contenant des produits ne peut pas être supprimée.');
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')->hideOnForm();
        yield TextField::new('name', 'Nom');
        yield SlugField::new('slug', 'Slug')->setTargetFieldName('name');
        yield TextareaField::new('description', 'Description')->hideOnIndex();
    }
}
