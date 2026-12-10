<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

/**
 * Ligne de commande : archive immuable (snapshot du produit à l'achat).
 */
#[ORM\Entity(repositoryClass: OrderItemRepository::class, readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_order_item_order_product', columns: ['order_id', 'product_id'])]
class OrderItem
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Product $product;

    #[ORM\Column(length: 150)]
    private string $productName;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $productImage;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $unitPriceInCents;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $quantity;

    private function __construct(Order $order, Product $product, int $quantity)
    {
        $this->id = new UuidV7();
        $this->order = $order;
        $this->product = $product;
        $this->productName = $product->getName();
        $this->productImage = $product->getImageFilename();
        $this->unitPriceInCents = $product->getPriceInCents();
        $this->quantity = $quantity;
    }

    /**
     * Crée une ligne en copiant nom, image et prix du produit à l'instant de l'achat.
     */
    public static function snapshot(Order $order, Product $product, int $quantity): self
    {
        return new self($order, $product, $quantity);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }
}
