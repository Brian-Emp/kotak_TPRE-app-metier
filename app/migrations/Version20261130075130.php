<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130075130 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE produit (id BINARY(16) NOT NULL, libelle VARCHAR(150) NOT NULL, prix_ttc INT NOT NULL, actif TINYINT NOT NULL, rayon_id BINARY(16) NOT NULL, categorie_fiscale_id BINARY(16) NOT NULL, INDEX IDX_29A5EC27D3202E52 (rayon_id), INDEX IDX_29A5EC27C3697CB9 (categorie_fiscale_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE produit ADD CONSTRAINT FK_29A5EC27D3202E52 FOREIGN KEY (rayon_id) REFERENCES rayon (id)');
        $this->addSql('ALTER TABLE produit ADD CONSTRAINT FK_29A5EC27C3697CB9 FOREIGN KEY (categorie_fiscale_id) REFERENCES categorie_fiscale (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE produit DROP FOREIGN KEY FK_29A5EC27D3202E52');
        $this->addSql('ALTER TABLE produit DROP FOREIGN KEY FK_29A5EC27C3697CB9');
        $this->addSql('DROP TABLE produit');
    }
}
