<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Paiement impossible ; le message est destiné à l'utilisateur.
 */
final class PaymentException extends \DomainException
{
    public function __construct(string $message, private readonly bool $backToCart = false)
    {
        parent::__construct($message);
    }

    /**
     * Vrai lorsque la commande n'est plus à jour (produit désactivé, prix modifié) : l'utilisateur doit repasser par le panier.
     */
    public function isBackToCart(): bool
    {
        return $this->backToCart;
    }

    public static function notPayable(): self
    {
        return new self('Cette commande ne peut plus être payée.');
    }

    public static function blocked(): self
    {
        return new self('Le paiement n\'a pas pu être effectué. Merci de vérifier votre commande.');
    }
}
