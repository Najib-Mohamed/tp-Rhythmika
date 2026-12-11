<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\CartLine;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Contenu de la page panier : lignes, modification des quantités, suppression, sous-total.
 * Émet `cart:updated` après chaque modification (rafraîchit le compteur de l'en-tête).
 */
#[AsLiveComponent]
final class CartLiveComponent
{
    use ComponentToolsTrait;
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

    /**
     * Fixe la quantité d'une ligne (appelée une seule fois par le client après sa série de clics).
     * Valeur bornée entre 1 et min(stock, MAX_QUANTITY) ; ligne inconnue ignorée.
     */
    #[LiveAction]
    public function setQuantity(#[LiveArg] string $id, #[LiveArg] int $quantity): void
    {
        if (isset($this->cart->getQuantities()[$id])) {
            // La quantité minimale d'une ligne est 1 : pour retirer un article, on utilise « remove ».
            $this->cart->setQuantity($id, max(1, min($quantity, CartService::MAX_QUANTITY)));
        }
        $this->afterChange();
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $id): void
    {
        $this->cart->remove($id);
        $this->afterChange();
    }

    private function afterChange(): void
    {
        $this->lines = null;
        $this->emit('cart:updated');
    }
}
