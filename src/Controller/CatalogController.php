<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogFilter;
use App\Entity\Category;
use App\Enum\ProductLevel;
use App\Service\CatalogService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogController extends AbstractController
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    #[Route('/produits', name: 'app_catalog', methods: ['GET'])]
    public function index(#[MapQueryString] CatalogFilter $filter = new CatalogFilter()): Response
    {
        $currentCategory = null;
        if (null !== $filter->categorie) {
            $currentCategory = $this->catalog->findCategoryBySlug($filter->categorie)
                ?? throw new NotFoundHttpException('Catégorie introuvable.');
        }

        $products = $this->catalog->search($filter);
        $pageCount = $this->catalog->countPages($products);
        if ($filter->page > $pageCount) {
            throw new NotFoundHttpException('Page introuvable.');
        }

        return $this->render('catalog/index.html.twig', [
            'products' => $products,
            'total' => $products->count(),
            'filter' => $filter,
            'current_category' => $currentCategory,
            'categories' => $this->catalog->getCategories(),
            'levels' => ProductLevel::cases(),
            'budget_steps' => CatalogService::BUDGET_STEPS,
            'per_page' => CatalogService::PER_PAGE,
            'page' => $filter->page,
            'page_count' => $pageCount,
        ]);
    }

    /**
     * Choix : la page catégorie redirige (301) vers le catalogue filtré, afin de n'avoir
     * qu'une seule page de listing (pagination et filtres de niveau mutualisés).
     */
    #[Route('/categorie/{slug}', name: 'app_category_show', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function category(string $slug): Response
    {
        $category = $this->catalog->findCategoryBySlug($slug);
        if (!$category instanceof Category) {
            throw new NotFoundHttpException('Catégorie introuvable.');
        }

        return $this->redirectToRoute('app_catalog', ['categorie' => $category->getSlug()], Response::HTTP_MOVED_PERMANENTLY);
    }
}
