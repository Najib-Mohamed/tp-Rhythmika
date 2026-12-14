<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Enum\ProductLevel;
use App\Repository\CategoryRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * CRUD des produits. Le stock est éditable (Product::setStock(), validé PositiveOrZero).
 *
 * @extends AbstractCrudController<Product>
 */
#[IsGranted('ROLE_ADMIN')]
final class ProductCrudController extends AbstractCrudController
{
    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('produit')
            ->setEntityLabelInPlural('Produits')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['name', 'slug', 'brand']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(ChoiceFilter::new('level', 'Niveau')->setChoices(self::niveauxPourFiltre()))
            ->add(BooleanFilter::new('isActive', 'Actif'));
    }

    public function configureActions(Actions $actions): Actions
    {
        // Sans catégorie, impossible de créer un produit : on masque l'action plutôt que de provoquer une erreur.
        return $actions->update(Crud::PAGE_INDEX, Action::NEW, fn (Action $action): Action => $action->displayIf(
            fn (): bool => $this->categories->count([]) > 0,
        ));
    }

    /**
     * Le constructeur de Product exige une catégorie : on pré-sélectionne la première (par nom). Le champ
     * « Catégorie » du formulaire est obligatoire et remplace cette valeur ; aucune catégorie n'est jamais créée ici.
     */
    public function createEntity(string $entityFqcn): Product
    {
        $categorie = $this->categories->findOneBy([], ['name' => 'ASC'])
            ?? throw $this->createAccessDeniedException('Créez d\'abord une catégorie avant d\'ajouter un produit.');

        return new Product($categorie, '', '', '', 0);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')->hideOnForm();
        yield TextField::new('name', 'Nom');
        yield SlugField::new('slug', 'Slug')->setTargetFieldName('name');
        yield AssociationField::new('category', 'Catégorie');
        yield TextField::new('brand', 'Marque')->hideOnIndex();
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield ChoiceField::new('level', 'Niveau')->setChoices(self::niveauxPourFormulaire());
        yield MoneyField::new('priceInCents', 'Prix')->setCurrency('EUR')->setStoredAsCents(true);
        yield IntegerField::new('stock', 'Stock')->setFormTypeOption('attr', ['min' => 0]);
        yield BooleanField::new('isActive', 'Actif')->renderAsSwitch();
        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('/uploads/products')
            ->hideOnForm();
        yield TextField::new('imageFile', 'Image (fichier)')
            ->setFormType(VichImageType::class)
            ->onlyOnForms();
        yield DateTimeField::new('createdAt', 'Créé le')->hideOnForm();
        yield DateTimeField::new('updatedAt', 'Modifié le')->hideOnForm();
    }

    /**
     * @return array<string, ProductLevel> libellé => case (pour le formulaire)
     */
    private static function niveauxPourFormulaire(): array
    {
        $choix = [];
        foreach (ProductLevel::cases() as $niveau) {
            $choix[$niveau->label()] = $niveau;
        }

        return $choix;
    }

    /**
     * @return array<string, string> libellé => valeur de stockage (pour le filtre)
     */
    private static function niveauxPourFiltre(): array
    {
        $choix = [];
        foreach (ProductLevel::cases() as $niveau) {
            $choix[$niveau->label()] = $niveau->value;
        }

        return $choix;
    }
}
