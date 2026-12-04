<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204101351 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE comptage (id BINARY(16) NOT NULL, theorique INT NOT NULL, compte INT NOT NULL, ecart INT NOT NULL, declare_le DATETIME NOT NULL, motif VARCHAR(255) DEFAULT NULL, justifie_le DATETIME DEFAULT NULL, session_id BINARY(16) NOT NULL, declare_par_id BINARY(16) NOT NULL, justifie_par_id BINARY(16) DEFAULT NULL, UNIQUE INDEX UNIQ_B12C461D613FECDF (session_id), INDEX IDX_B12C461D8B43E2A (declare_par_id), INDEX IDX_B12C461D12CB706 (justifie_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE comptage ADD CONSTRAINT FK_B12C461D613FECDF FOREIGN KEY (session_id) REFERENCES session_caisse (id)');
        $this->addSql('ALTER TABLE comptage ADD CONSTRAINT FK_B12C461D8B43E2A FOREIGN KEY (declare_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE comptage ADD CONSTRAINT FK_B12C461D12CB706 FOREIGN KEY (justifie_par_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE comptage DROP FOREIGN KEY FK_B12C461D613FECDF');
        $this->addSql('ALTER TABLE comptage DROP FOREIGN KEY FK_B12C461D8B43E2A');
        $this->addSql('ALTER TABLE comptage DROP FOREIGN KEY FK_B12C461D12CB706');
        $this->addSql('DROP TABLE comptage');
    }
}
