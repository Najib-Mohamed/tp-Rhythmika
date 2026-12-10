<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'un compte existe déjà pour l'adresse e-mail (contrainte d'unicité en base).
 */
final class EmailAlreadyUsedException extends \DomainException
{
}
