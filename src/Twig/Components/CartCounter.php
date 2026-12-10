<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Lien « Panier » de l'en-tête avec son badge. Se rafraîchit à l'événement Live `cart:updated`.
 */
#[AsLiveComponent]
final class CartCounter
{
    use DefaultActionTrait;

    /** `desktop` (libellé + badge) ou `mobile` (icône seule). */
    #[LiveProp]
    public string $variant = 'desktop';

    /** Page panier courante (la route n'est plus connue lors d'un rafraîchissement Live). */
    #[LiveProp]
    public bool $active = false;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCount(): int
    {
        return $this->cart->count();
    }

    #[LiveListener('cart:updated')]
    public function refresh(): void
    {
        // Rien à faire : le nouveau rendu relit le panier en session.
    }
}
