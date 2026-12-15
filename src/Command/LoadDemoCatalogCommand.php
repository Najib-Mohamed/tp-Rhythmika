<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\DemoCatalogLoader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Charge le catalogue de démonstration (catégories et produits) sans aucun compte ni commande.
 */
#[AsCommand(name: 'app:load-demo-catalog', description: 'Charge le catalogue de démonstration (7 catégories, 36 produits), sans utilisateur ni commande.')]
final class LoadDemoCatalogCommand extends Command
{
    public function __construct(private readonly DemoCatalogLoader $loader)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->loader->isCatalogEmpty()) {
            $io->error('Le catalogue contient déjà des produits : chargement refusé.');

            return Command::FAILURE;
        }

        $products = $this->loader->load();
        $io->success(\sprintf('%d produits de démonstration chargés.', \count($products)));

        return Command::SUCCESS;
    }
}
