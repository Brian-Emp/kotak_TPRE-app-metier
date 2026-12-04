<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204130838 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE ventilation_journee (id BINARY(16) NOT NULL, type VARCHAR(20) NOT NULL, libelle VARCHAR(100) NOT NULL, taux_valeur INT DEFAULT NULL, montant_ht INT NOT NULL, montant_tva INT NOT NULL, montant_ttc INT NOT NULL, journee_id BINARY(16) NOT NULL, INDEX IDX_315966ACCF066148 (journee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ventilation_journee ADD CONSTRAINT FK_315966ACCF066148 FOREIGN KEY (journee_id) REFERENCES journee (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE ventilation_journee DROP FOREIGN KEY FK_315966ACCF066148');
        $this->addSql('DROP TABLE ventilation_journee');
    }
}
