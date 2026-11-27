<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261127174442 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE caisse (id BINARY(16) NOT NULL, libelle VARCHAR(50) NOT NULL, actif TINYINT NOT NULL, boutique_id BINARY(16) NOT NULL, INDEX IDX_B2A353C8AB677BE6 (boutique_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE caisse ADD CONSTRAINT FK_B2A353C8AB677BE6 FOREIGN KEY (boutique_id) REFERENCES boutique (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE caisse DROP FOREIGN KEY FK_B2A353C8AB677BE6');
        $this->addSql('DROP TABLE caisse');
    }
}
