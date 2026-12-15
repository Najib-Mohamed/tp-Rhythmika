<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductContraintesTest extends TestCase
{
    /** @var list<string> */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }
    }

    private function validateur(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    private function produitValide(): Product
    {
        $produit = Fabrique::produit('Cajon', 15_900, 5);
        $produit->setSlug('cajon');

        return $produit;
    }

    private function violationsSur(ConstraintViolationListInterface $violations, string $propriete): int
    {
        $nombre = 0;
        foreach ($violations as $violation) {
            if ($violation->getPropertyPath() === $propriete) {
                ++$nombre;
            }
        }

        return $nombre;
    }

    /**
     * Génère une petite image PNG (quelques centaines d'octets) aux dimensions données.
     */
    private function imagePng(int $largeur, int $hauteur): File
    {
        $chemin = sys_get_temp_dir().'/test-image-'.bin2hex(random_bytes(4)).'.png';
        $image = imagecreatetruecolor($largeur, $hauteur);
        self::assertNotFalse($image, 'GD doit pouvoir créer l\'image de test.');
        imagepng($image, $chemin, 9);
        $this->fichiers[] = $chemin;

        return new File($chemin);
    }

    public function testUnProduitValideNeLeveAucuneViolation(): void
    {
        $produit = $this->produitValide();
        $validateur = $this->validateur();
        foreach (['name', 'slug', 'priceInCents', 'stock', 'description'] as $propriete) {
            self::assertCount(0, $validateur->validateProperty($produit, $propriete), \sprintf('La propriété %s du produit de référence doit être valide.', $propriete));
        }
    }

    public function testUnStockDeUnMillionEstAccepte(): void
    {
        $produit = $this->produitValide()->setStock(1_000_000);

        self::assertSame(0, $this->violationsSur($this->validateur()->validateProperty($produit, 'stock'), 'stock'), 'La limite haute est incluse.');
    }

    public function testUnStockDeUnMillionEtUnEstRefuse(): void
    {
        $produit = $this->produitValide()->setStock(1_000_001);

        $violations = $this->validateur()->validateProperty($produit, 'stock');

        self::assertSame(1, $this->violationsSur($violations, 'stock'), 'Un stock supérieur à 1 000 000 doit être refusé.');
        self::assertStringContainsString('ne peut pas dépasser 1000000', (string) $violations[0]->getMessage());
    }

    public function testUneImageTropLargeEstRefusee(): void
    {
        $produit = $this->produitValide();
        $produit->setImageFile($this->imagePng(4001, 1));

        $violations = $this->validateur()->validateProperty($produit, 'imageFile');

        self::assertSame(1, $this->violationsSur($violations, 'imageFile'), 'Une largeur de 4001 px doit être refusée.');
        self::assertStringContainsString('La largeur de l\'image ne doit pas dépasser 4000 px', (string) $violations[0]->getMessage());
    }

    public function testUneImageTropHauteEstRefusee(): void
    {
        $produit = $this->produitValide();
        $produit->setImageFile($this->imagePng(1, 4001));

        $violations = $this->validateur()->validateProperty($produit, 'imageFile');

        self::assertSame(1, $this->violationsSur($violations, 'imageFile'), 'Une hauteur de 4001 px doit être refusée.');
        self::assertStringContainsString('La hauteur de l\'image ne doit pas dépasser 4000 px', (string) $violations[0]->getMessage());
    }

    public function testUneImageAuxDimensionsLimitesEstAcceptee(): void
    {
        $produit = $this->produitValide();
        $produit->setImageFile($this->imagePng(4000, 1));

        self::assertSame(0, $this->violationsSur($this->validateur()->validateProperty($produit, 'imageFile'), 'imageFile'), 'Une largeur de 4000 px est tolérée.');
    }

    public function testUnFichierQuiNEstPasUneImageEstRefuse(): void
    {
        $chemin = sys_get_temp_dir().'/test-texte-'.bin2hex(random_bytes(4)).'.txt';
        file_put_contents($chemin, 'pas une image');
        $this->fichiers[] = $chemin;
        $produit = $this->produitValide();
        $produit->setImageFile(new File($chemin));

        self::assertSame(1, $this->violationsSur($this->validateur()->validateProperty($produit, 'imageFile'), 'imageFile'), 'Seuls JPEG, PNG et WebP sont acceptés.');
    }

    public function testLaConfigurationDeLaContrainteImageFixeLesLimites(): void
    {
        $attributs = new \ReflectionProperty(Product::class, 'imageFile')->getAttributes(Image::class);
        self::assertCount(1, $attributs, 'La propriété imageFile porte une contrainte Image.');

        /** @var Image $contrainte */
        $contrainte = $attributs[0]->newInstance();

        self::assertSame(4000, $contrainte->maxWidth);
        self::assertSame(4000, $contrainte->maxHeight);
        self::assertSame(16_000_000, $contrainte->maxPixels, 'Plafond de pixels contre les bombes de décompression.');
        self::assertSame(2_000_000, $contrainte->maxSize, 'Taille de fichier limitée à 2 Mo.');
        self::assertSame(['image/jpeg', 'image/png', 'image/webp'], $contrainte->mimeTypes);
    }
}
