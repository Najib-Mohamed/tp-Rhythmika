<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;

/**
 * Outils de construction d'entités pour les tests unitaires (sans base de données).
 */
final class Fabrique
{
    public static function produit(string $nom = 'Cajón Schlagwerk', int $prix = 15900, int $stock = 0, string $slug = 'cajon-schlagwerk'): Product
    {
        $produit = new Product(new Category('Percussions à main', 'percussions-a-main'), $nom, $slug, 'Description', $prix);
        if ($stock > 0) {
            $produit->increaseStock($stock);
        }

        return $produit;
    }

    public static function utilisateur(string $email = 'client@rhythmika.test'): User
    {
        return new User($email, 'Camille', 'Durand');
    }
}
