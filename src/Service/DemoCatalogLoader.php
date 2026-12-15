<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\ProductLevel;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Charge le catalogue de démonstration (7 catégories, 36 produits) depuis `config/demo-catalog.json`.
 *
 * Source indépendante de Foundry et des fixtures (absents d'un build de production) : utilisée par la
 * commande `app:load-demo-catalog` et par `AppStory`. Aucun utilisateur ni commande n'est créé.
 * Montants en centimes (int).
 */
final class DemoCatalogLoader
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $products,
        #[Autowire('%kernel.project_dir%/config/demo-catalog.json')]
        private readonly string $sourceFile,
    ) {
    }

    /**
     * Indique si au moins un produit existe déjà (le chargement est alors refusé).
     */
    public function isCatalogEmpty(): bool
    {
        return 0 === $this->products->count([]);
    }

    /**
     * @return list<Product> produits créés, dans l'ordre du fichier
     *
     * @throws \LogicException si le catalogue contient déjà des produits
     */
    public function load(): array
    {
        if (!$this->isCatalogEmpty()) {
            throw new \LogicException('Le catalogue contient déjà des produits : chargement de démonstration refusé.');
        }

        $data = $this->readSource();
        $slugger = new AsciiSlugger('fr');

        return $this->entityManager->wrapInTransaction(function () use ($data, $slugger): array {
            $categories = [];
            $images = [];
            foreach ($data['categories'] as $row) {
                $category = new Category($row['name'], strtolower((string) $slugger->slug($row['name'])));
                $category->setDescription($row['description']);
                $this->entityManager->persist($category);
                $categories[$row['key']] = $category;
                $images[$row['key']] = $row['image'];
            }

            $created = [];
            foreach ($data['products'] as $row) {
                $fullName = $row['brand'].' '.$row['name'];
                $product = new Product(
                    $categories[$row['category']],
                    $fullName,
                    strtolower((string) $slugger->slug($fullName)),
                    $row['description'],
                    $row['priceInCents'],
                );
                $product->setBrand($row['brand'])
                    ->setLevel(ProductLevel::from($row['level']))
                    ->setImageFilename($images[$row['category']])
                    ->setIsActive($row['active']);
                if ($row['stock'] > 0) {
                    $product->increaseStock($row['stock']);
                }
                $this->entityManager->persist($product);
                $created[] = $product;
            }

            $this->entityManager->flush();

            return $created;
        });
    }

    /**
     * @return array{categories: list<array{key: string, name: string, description: string, image: string}>, products: list<array{category: string, brand: string, name: string, description: string, priceInCents: int, stock: int, level: string, active: bool}>}
     */
    private function readSource(): array
    {
        $json = file_get_contents($this->sourceFile);
        if (false === $json) {
            throw new \RuntimeException(\sprintf('Fichier de catalogue de démonstration illisible : %s', $this->sourceFile));
        }

        /** @var array{categories: list<array{key: string, name: string, description: string, image: string}>, products: list<array{category: string, brand: string, name: string, description: string, priceInCents: int, stock: int, level: string, active: bool}>} $data */
        $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

        return $data;
    }
}
