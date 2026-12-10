<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use App\Enum\ProductLevel;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Montants en centimes (int) : jamais de float.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'category' => CategoryFactory::new(),
            'name' => 'Produit '.self::faker()->unique()->numerify('######'),
            'description' => self::faker()->paragraph(),
            'priceInCents' => self::faker()->numberBetween(990, 99_900),
            'brand' => self::faker()->randomElement(['Pearl', 'Tama', 'Meinl', 'Zildjian']),
            'level' => self::faker()->randomElement(ProductLevel::cases()),
            'stock' => self::faker()->numberBetween(0, 30),
            'imageFilename' => null,
            'isActive' => true,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Product {
            $name = (string) $attributes['name'];
            // Slug dérivé du nom (unique tant que les noms le sont).
            $slug = (string) ($attributes['slug'] ?? strtolower((string) (new AsciiSlugger('fr'))->slug($name)));

            $product = new Product(
                $attributes['category'],
                $name,
                $slug,
                (string) $attributes['description'],
                (int) $attributes['priceInCents'],
            );
            $product->setBrand($attributes['brand'] ?? null)
                ->setLevel($attributes['level'] ?? ProductLevel::Beginner)
                ->setImageFilename($attributes['imageFilename'] ?? null)
                ->setIsActive((bool) ($attributes['isActive'] ?? true));

            if ((int) ($attributes['stock'] ?? 0) > 0) {
                $product->increaseStock((int) $attributes['stock']);
            }

            return $product;
        });
    }
}
