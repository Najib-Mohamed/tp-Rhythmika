<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\ProductFactory;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class LoadDemoCatalogCommandTest extends IntegrationTestCase
{
    private function testeur(): CommandTester
    {
        return new CommandTester(new Application(self::$kernel)->find('app:load-demo-catalog'));
    }

    /**
     * @param class-string $classe
     */
    private function compter(string $classe): int
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getRepository($classe)->count([]);
    }

    public function testChargeLeCatalogueSansUtilisateurNiCommande(): void
    {
        $testeur = $this->testeur();

        $code = $testeur->execute([]);

        self::assertSame(Command::SUCCESS, $code, $testeur->getDisplay());
        self::assertSame(7, $this->compter(Category::class));
        self::assertSame(36, $this->compter(Product::class));
        self::assertSame(0, $this->compter(User::class));
        self::assertSame(0, $this->compter(Order::class));
    }

    public function testLesImagesDeDemoExistentDansLesUploads(): void
    {
        $this->testeur()->execute([]);

        $dossier = static::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/';
        foreach (static::getContainer()->get(EntityManagerInterface::class)->getRepository(Product::class)->findAll() as $produit) {
            self::assertFileExists($dossier.$produit->getImageFilename());
        }
    }

    public function testRefuseSiLeCatalogueNEstPasVide(): void
    {
        ProductFactory::createOne(['name' => 'Produit existant']);
        $testeur = $this->testeur();

        $code = $testeur->execute([]);

        self::assertSame(Command::FAILURE, $code);
        self::assertSame(1, $this->compter(Product::class));
    }
}
