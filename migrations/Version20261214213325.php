<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute la colonne de version (verrou optimiste) de Product.
 */
final class Version20261214213325 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Verrou optimiste : colonne version sur product (1 pour les lignes existantes).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD version INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product DROP version');
    }
}
