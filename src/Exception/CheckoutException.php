<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsque le panier ne permet pas de passer commande.
 */
final class CheckoutException extends \RuntimeException
{
    public static function emptyCart(): self
    {
        return new self('Votre panier est vide.');
    }

    public static function cartChanged(): self
    {
        return new self('Votre panier a été mis à jour (stock ou disponibilité) : vérifiez-le avant de commander.');
    }
}
