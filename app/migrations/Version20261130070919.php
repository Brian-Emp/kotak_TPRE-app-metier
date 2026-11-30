<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130070919 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE regle_taux (id BINARY(16) NOT NULL, mode VARCHAR(255) NOT NULL, categorie_fiscale_id BINARY(16) NOT NULL, taux_id BINARY(16) NOT NULL, UNIQUE INDEX regle_unique (categorie_fiscale_id, mode), INDEX IDX_D25E5299C3697CB9 (categorie_fiscale_id), INDEX IDX_D25E5299405A0C57 (taux_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE regle_taux ADD CONSTRAINT FK_D25E5299C3697CB9 FOREIGN KEY (categorie_fiscale_id) REFERENCES categorie_fiscale (id)');
        $this->addSql('ALTER TABLE regle_taux ADD CONSTRAINT FK_D25E5299405A0C57 FOREIGN KEY (taux_id) REFERENCES taux_tva (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE regle_taux DROP FOREIGN KEY FK_D25E5299C3697CB9');
        $this->addSql('ALTER TABLE regle_taux DROP FOREIGN KEY FK_D25E5299405A0C57');
        $this->addSql('DROP TABLE regle_taux');
    }
}
