<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130070430 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE categorie_fiscale (id BINARY(16) NOT NULL, libelle VARCHAR(100) NOT NULL, UNIQUE INDEX UNIQ_2F168408A4D60759 (libelle), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE taux_tva (id BINARY(16) NOT NULL, code VARCHAR(20) NOT NULL, valeur INT NOT NULL, UNIQUE INDEX UNIQ_71F260E877153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE categorie_fiscale');
        $this->addSql('DROP TABLE taux_tva');
    }
}
