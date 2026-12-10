<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Abstraction de la passerelle de paiement : permet de remplacer la simulation interne
 * par un prestataire réel (par ex. Stripe en mode test) sans toucher aux contrôleurs.
 */
interface PaymentGatewayInterface
{
    /**
     * Démarre un paiement pour la commande et renvoie l'URL vers laquelle rediriger le client.
     */
    public function initiate(Order $order): string;

    /**
     * Encaisse la commande côté passerelle et renvoie la référence de transaction à conserver.
     */
    public function capture(Order $order): string;
}
