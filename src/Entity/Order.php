<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'orders')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\Index(name: 'idx_order_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_order_payment_reference', columns: ['payment_reference'])]
#[ORM\UniqueConstraint(name: 'uniq_order_reference', columns: ['reference'])]
class Order
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $customer;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $reference = null;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    private int $totalInCents = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $paymentReference = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $items;

    public function __construct(User $customer)
    {
        $this->id = new UuidV7();
        $this->customer = $customer;
        $this->items = new ArrayCollection();
        $this->initializeTimestamps();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): User
    {
        return $this->customer;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    /**
     * Attribue la référence lisible (RHY-AAAA-NNNNNN) : une seule fois, tant que la commande est au statut « panier ».
     */
    public function assignReference(string $reference): void
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('La référence ne peut être attribuée que sur une commande au statut « panier ».');
        }
        if (null !== $this->reference) {
            throw new \LogicException('Cette commande possède déjà une référence.');
        }
        if (1 !== preg_match('/^RHY-\d{4}-\d{6,}$/', $reference)) {
            throw new \LogicException(\sprintf('Format de référence invalide : « %s ».', $reference));
        }

        $this->reference = $reference;
    }

    /**
     * Nombre total d'articles (somme des quantités des lignes).
     */
    public function getItemCount(): int
    {
        $count = 0;
        foreach ($this->items as $item) {
            $count += $item->getQuantity();
        }

        return $count;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservé au marking store du workflow « order_process ».
     */
    public function getMarking(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservé au marking store du workflow « order_process » : ne jamais l'appeler directement.
     *
     * @param array<string, mixed> $context
     */
    public function setMarking(OrderStatus $marking, array $context = []): void
    {
        $this->status = $marking;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    public function getPaymentReference(): ?string
    {
        return $this->paymentReference;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    /**
     * Enregistre le paiement (date et référence de transaction) ; appelé uniquement par le listener de la transition « pay ».
     */
    public function recordPayment(string $paymentReference, \DateTimeImmutable $paidAt): void
    {
        if (OrderStatus::PendingPayment !== $this->status) {
            throw new \LogicException('Le paiement ne peut être enregistré que sur une commande en attente de paiement.');
        }
        if (null !== $this->paidAt) {
            throw new \LogicException('Le paiement de cette commande est déjà enregistré.');
        }

        $this->paymentReference = $paymentReference;
        $this->paidAt = $paidAt;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(Product $product, int $quantity): OrderItem
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Les lignes ne peuvent être modifiées que sur une commande au statut « panier ».');
        }
        if ($quantity < 1) {
            throw new \LogicException('La quantité doit être supérieure ou égale à 1.');
        }
        foreach ($this->items as $existing) {
            if ($existing->getProduct()?->getId()->equals($product->getId())) {
                throw new \LogicException('Ce produit est déjà présent dans la commande.');
            }
        }

        $item = OrderItem::snapshot($this, $product, $quantity);
        $this->items->add($item);
        $this->totalInCents += $item->getLineTotalInCents();

        return $item;
    }
}
