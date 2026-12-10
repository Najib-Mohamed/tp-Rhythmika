<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Résultat d'un paiement renvoyé par la passerelle (valeur utilisée dans l'URL de retour).
 */
enum PaymentOutcome: string
{
    case Success = 'succes';
    case Failure = 'echec';
    case Abandoned = 'abandon';
}
