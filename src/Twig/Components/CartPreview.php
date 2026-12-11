<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\CartLine;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Aperçu en lecture seule du panier, affiché dans la modale de l'en-tête.
 * Chargé à la demande (`loading="lazy"`) et rafraîchi par l'événement Live `cart:updated`.
 */
#[AsLiveComponent]
final class CartPreview
{
    use DefaultActionTrait;

    /** @var list<CartLine>|null */
    private ?array $lines = null;

    public function __construct(private readonly CartService $cart)
    {
    }

    /**
     * @return list<CartLine>
     */
    public function getLines(): array
    {
        return $this->lines ??= $this->cart->getLines();
    }

    public function getSubtotalInCents(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->totalInCents, $this->getLines()));
    }

    public function getItemCount(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->quantity, $this->getLines()));
    }

    #[LiveListener('cart:updated')]
    public function refresh(): void
    {
        $this->lines = null;
    }
}
