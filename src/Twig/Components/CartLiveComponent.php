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

    #[LiveAction]
    public function increment(#[LiveArg] string $id): void
    {
        $this->change($id, 1);
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $id): void
    {
        $this->change($id, -1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $id): void
    {
        $this->cart->remove($id);
        $this->afterChange();
    }

    private function change(string $id, int $delta): void
    {
        $current = $this->cart->getQuantities()[$id] ?? null;
        // La quantité minimale d'une ligne est 1 : pour retirer un article, on utilise « remove ».
        if (null !== $current && $current + $delta >= 1) {
            $this->cart->setQuantity($id, $current + $delta);
        }
        $this->afterChange();
    }

    private function afterChange(): void
    {
        $this->lines = null;
        $this->emit('cart:updated');
    }
}
