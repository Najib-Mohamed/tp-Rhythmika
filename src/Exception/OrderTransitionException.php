<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Transition de commande refusée depuis le back-office ; le message est destiné à l'administrateur.
 */
final class OrderTransitionException extends \DomainException
{
    public static function notAllowed(string $transition): self
    {
        return new self(\sprintf('La transition « %s » n\'est pas autorisée depuis le back-office.', $transition));
    }

    public static function blocked(string $label, string $reason): self
    {
        return new self(\sprintf('Action « %s » impossible : %s', $label, $reason));
    }
}
