<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\ProductLevel;
use App\Exception\InsufficientStockException;
use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_product_active_created', columns: ['is_active', 'created_at'])]
#[ORM\Index(name: 'idx_product_level', columns: ['level'])]
#[UniqueEntity(fields: ['slug'], message: 'Ce slug est déjà utilisé.')]
#[Vich\Uploadable]
class Product
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'La catégorie est obligatoire.')]
    private Category $category;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 150, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    private string $name;

    #[ORM\Column(length: 170, unique: true)]
    #[Assert\NotBlank(message: 'Le slug est obligatoire.')]
    #[Assert\Length(max: 170, maxMessage: 'Le slug ne peut pas dépasser {{ limit }} caractères.')]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Le slug ne doit contenir que des minuscules, chiffres et tirets.')]
    private string $slug;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: 'La marque ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $brand = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'La description est obligatoire.')]
    private string $description;

    #[ORM\Column(length: 20, enumType: ProductLevel::class)]
    #[Assert\NotNull(message: 'Le niveau est obligatoire.')]
    private ProductLevel $level = ProductLevel::Beginner;

    /** Prix en centimes (ex. 1999 pour 19,99 €). */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    #[Assert\Positive(message: 'Le prix doit être strictement positif.')]
    #[Assert\LessThanOrEqual(value: 10_000_000, message: 'Le prix ne peut pas dépasser {{ compared_value }} centimes.')]
    private int $priceInCents;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero(message: 'Le stock ne peut pas être négatif.')]
    #[Assert\LessThanOrEqual(value: 1_000_000, message: 'Le stock ne peut pas dépasser {{ compared_value }} unités.')]
    private int $stock = 0;

    /** Numéro de version (verrou optimiste) : incrémenté par Doctrine à chaque mise à jour de la ligne. */
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '2M',
        maxWidth: 4000,
        maxHeight: 4000,
        maxPixels: 16_000_000,
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxSizeMessage: 'L\'image ne doit pas dépasser {{ limit }} {{ suffix }}.',
        mimeTypesMessage: 'Formats acceptés : JPEG, PNG ou WebP.',
        maxWidthMessage: 'La largeur de l\'image ne doit pas dépasser {{ max_width }} px (actuellement {{ width }} px).',
        maxHeightMessage: 'La hauteur de l\'image ne doit pas dépasser {{ max_height }} px (actuellement {{ height }} px).',
        maxPixelsMessage: 'L\'image ne doit pas dépasser {{ max_pixels }} pixels (actuellement {{ pixels }}).',
    )]
    private ?File $imageFile = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    public function __construct(Category $category, string $name, string $slug, string $description, int $priceInCents)
    {
        $this->id = new UuidV7();
        $this->category = $category;
        $this->name = $name;
        $this->slug = $slug;
        $this->description = $description;
        $this->priceInCents = $priceInCents;
        $this->initializeTimestamps();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function setBrand(?string $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getLevel(): ProductLevel
    {
        return $this->level;
    }

    public function setLevel(ProductLevel $level): static
    {
        $this->level = $level;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    /**
     * Fixe le stock (saisie depuis le back-office). La contrainte PositiveOrZero de la propriété est
     * validée par le formulaire ; les ventes passent toujours par decrementStock().
     */
    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    /**
     * Ajoute au stock (création, réapprovisionnement depuis l'admin ou les fixtures).
     */
    public function increaseStock(int $quantity): static
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être strictement positive.');
        }
        $this->stock += $quantity;

        return $this;
    }

    /**
     * @throws \InvalidArgumentException  si la quantité n'est pas strictement positive
     * @throws InsufficientStockException si le stock disponible est insuffisant
     */
    public function decrementStock(int $quantity): static
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité à retirer doit être strictement positive.');
        }
        if ($quantity > $this->stock) {
            throw new InsufficientStockException(\sprintf('Stock insuffisant pour « %s » : %d demandé, %d disponible.', $this->name, $quantity, $this->stock));
        }
        $this->stock -= $quantity;

        return $this;
    }

    public function isAvailable(): bool
    {
        return $this->isActive && $this->stock > 0;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    public function setImageFile(?File $imageFile = null): static
    {
        $this->imageFile = $imageFile;
        if (null !== $imageFile) {
            // Force la mise à jour de l'entité pour que Vich traite le fichier.
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }
}
