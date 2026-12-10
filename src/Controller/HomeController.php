<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CatalogService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(CatalogService $catalog): Response
    {
        return $this->render('home/index.html.twig', [
            'featured_categories' => $catalog->getFeaturedCategories(3),
            'latest_products' => $catalog->getLatestAvailable(3),
            'beginner_products' => $catalog->getBeginnerSelection(3),
        ]);
    }
}
