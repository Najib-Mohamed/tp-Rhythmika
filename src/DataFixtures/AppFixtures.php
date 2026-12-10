<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\AppStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Charge la story Foundry de démo (catalogue, comptes, paniers).
 */
class AppFixtures extends Fixture
{
    public function __construct(#[Autowire('%kernel.environment%')] private readonly string $environment)
    {
    }

    public function load(ObjectManager $manager): void
    {
        // Les fixtures créent des comptes aux mots de passe connus : jamais hors dev et test.
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException(\sprintf('Chargement des fixtures refusé dans l\'environnement « %s » (autorisé : dev, test).', $this->environment));
        }

        AppStory::load();
    }
}
