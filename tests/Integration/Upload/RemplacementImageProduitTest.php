<?php

declare(strict_types=1);

namespace App\Tests\Integration\Upload;

use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Vich (delete_on_update / delete_on_remove à false) : un fichier d'image n'est jamais supprimé automatiquement,
 * car il peut être partagé entre produits et référencé par OrderItem::productImage.
 */
final class RemplacementImageProduitTest extends IntegrationTestCase
{
    /** @var list<string> */
    private array $nettoyage = [];

    protected function tearDown(): void
    {
        foreach ($this->nettoyage as $chemin) {
            @unlink($chemin);
        }
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function dossier(): string
    {
        return static::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products';
    }

    /**
     * Recule la date de mise à jour puis relit le produit : Doctrine compare les dates à la seconde, et
     * Product::setImageFile() ne déclenche l'envoi que si updatedAt change (cas réel d'une requête ultérieure).
     */
    private function relireVieilli(Product $produit): Product
    {
        $this->em()->getConnection()->executeStatement("UPDATE product SET updated_at = '2020-01-01 00:00:00' WHERE id = :id", ['id' => $produit->getId()->toBinary()]);
        $this->em()->clear();

        return $this->em()->find(Product::class, $produit->getId());
    }

    private function televersement(string $nom): UploadedFile
    {
        $source = sys_get_temp_dir().'/'.bin2hex(random_bytes(4)).'-'.$nom;
        $image = imagecreatetruecolor(4, 4);
        imagepng($image, $source);
        $this->nettoyage[] = $source;

        // Mode « test » : le fichier est accepté sans être issu d'un vrai téléversement HTTP.
        return new UploadedFile($source, $nom, 'image/png', null, true);
    }

    public function testRemplacerLImageNeSupprimePasLAncienFichier(): void
    {
        $produit = $this->relireVieilli(ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'imageFilename' => null]));

        $produit->setImageFile($this->televersement('ancienne.png'));
        $this->em()->flush();
        $ancien = (string) $produit->getImageFilename();
        $this->nettoyage[] = $this->dossier().'/'.$ancien;
        self::assertFileExists($this->dossier().'/'.$ancien, 'Le premier fichier doit être déposé dans public/uploads/products.');

        // Requête suivante : le produit est relu en base, comme dans le back-office.
        $produit = $this->relireVieilli($produit);
        $produit->setImageFile($this->televersement('nouvelle.png'));
        $this->em()->flush();
        $nouveau = (string) $produit->getImageFilename();
        $this->nettoyage[] = $this->dossier().'/'.$nouveau;

        self::assertNotSame($ancien, $nouveau, 'Le produit doit pointer vers le nouveau fichier.');
        self::assertFileExists($this->dossier().'/'.$nouveau);
        self::assertFileExists($this->dossier().'/'.$ancien, 'L\'ancien fichier ne doit pas être supprimé (delete_on_update: false).');
    }

    public function testSupprimerLeProduitNeSupprimePasLeFichier(): void
    {
        $produit = $this->relireVieilli(ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'imageFilename' => null]));
        $produit->setImageFile($this->televersement('conservee.png'));
        $this->em()->flush();
        $fichier = $this->dossier().'/'.$produit->getImageFilename();
        $this->nettoyage[] = $fichier;

        $this->em()->remove($this->em()->find(Product::class, $produit->getId()));
        $this->em()->flush();

        self::assertFileExists($fichier, 'Le fichier doit survivre à la suppression du produit (delete_on_remove: false).');
    }
}
