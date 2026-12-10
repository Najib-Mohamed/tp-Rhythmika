<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton « Ajouter au panier » (cartes produit : quantité 1 ; fiche produit : avec sélecteur de quantité).
 *
 * Événements : émet `cart:updated` (écouté par CartCounter) et déclenche l'événement navigateur
 * `cart:notify` ({message, type}) affiché en toast par le contrôleur Stimulus `cart-toast`.
 */
#[AsLiveComponent]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** UUID (RFC 4122) du produit. */
    #[LiveProp]
    public string $productId = '';

    /** Quantité choisie, modifiable côté client, bornée entre 1 et le stock (PreReRender). */
    #[LiveProp(writable: true)]
    public int $quantity = 1;

    /** Affiche le sélecteur de quantité (fiche produit) ; sinon bouton simple pour la carte. */
    #[LiveProp]
    public bool $withQuantity = false;

    private ?Product $product = null;
    private bool $productLoaded = false;

    public function __construct(
        private readonly ProductRepository $products,
        private readonly CartService $cart,
    ) {
    }

    public function getProduct(): ?Product
    {
        if (!$this->productLoaded) {
            $this->product = $this->products->findActiveByUuids([$this->productId])[0] ?? null;
            $this->productLoaded = true;
        }

        return $this->product;
    }

    public function isAvailable(): bool
    {
        return $this->getProduct()?->isAvailable() ?? false;
    }

    public function getMaxQuantity(): int
    {
        $product = $this->getProduct();

        return null === $product ? 1 : max(1, $this->cart->maxFor($product));
    }

    #[PreReRender]
    public function clampQuantity(): void
    {
        $this->quantity = max(1, min($this->quantity, $this->getMaxQuantity()));
    }

    #[LiveAction]
    public function increment(): void
    {
        $this->quantity = min($this->quantity + 1, $this->getMaxQuantity());
    }

    #[LiveAction]
    public function decrement(): void
    {
        $this->quantity = max(1, $this->quantity - 1);
    }

    #[LiveAction]
    public function add(): void
    {
        $product = $this->getProduct();
        if (null === $product || !$product->isAvailable()) {
            $this->dispatchBrowserEvent('cart:notify', ['message' => 'Ce produit n\'est plus disponible.', 'type' => 'error']);
            $this->emit('cart:updated');

            return;
        }

        $this->clampQuantity();
        $added = $this->cart->add($product, $this->quantity);

        if ($added < 1) {
            $this->dispatchBrowserEvent('cart:notify', ['message' => 'Stock maximum déjà atteint dans votre panier.', 'type' => 'warning']);

            return;
        }

        $this->emit('cart:updated');
        $this->dispatchBrowserEvent('cart:notify', ['message' => 'Produit ajouté au panier', 'type' => 'success']);
    }
}
