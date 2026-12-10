<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Niveau de pratique visé par un produit.
 */
enum ProductLevel: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    public function label(): string
    {
        return match ($this) {
            self::Beginner => 'Débutant',
            self::Intermediate => 'Intermédiaire',
            self::Advanced => 'Confirmé',
        };
    }
}
