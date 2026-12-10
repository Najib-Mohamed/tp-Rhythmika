<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Référence lisible des commandes (étape 9, ADR 0002).
 */
final class Version20261210150223 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Référence de commande (colonne unique) et table des compteurs annuels order_reference_counter';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE order_reference_counter (year SMALLINT UNSIGNED NOT NULL, last_value INT UNSIGNED DEFAULT 0 NOT NULL, PRIMARY KEY (year)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE orders ADD reference VARCHAR(20) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_order_reference ON orders (reference)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_order_reference ON orders');
        $this->addSql('ALTER TABLE orders DROP reference');
        $this->addSql('DROP TABLE order_reference_counter');
    }
}
