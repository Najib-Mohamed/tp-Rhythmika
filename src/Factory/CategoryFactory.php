<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->unique()->words(2, true),
            'description' => self::faker()->sentence(12),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Category {
            $name = (string) $attributes['name'];
            $slug = (string) ($attributes['slug'] ?? strtolower((string) (new AsciiSlugger('fr'))->slug($name)));

            $category = new Category($name, $slug);
            $category->setDescription($attributes['description'] ?? null);

            return $category;
        });
    }
}
