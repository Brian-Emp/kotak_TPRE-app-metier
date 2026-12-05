<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261205172844 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F-12 : ancrage de la fin des chaînes du journal à la clôture de la journée';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ancrage_cloture (id BINARY(16) NOT NULL, chaine VARCHAR(20) NOT NULL, dernier_numero INT NOT NULL, dernier_condense VARCHAR(64) NOT NULL, journee_id BINARY(16) NOT NULL, caisse_id BINARY(16) NOT NULL, UNIQUE INDEX ancrage_journee_caisse_chaine_unique (journee_id, caisse_id, chaine), INDEX IDX_6037F7D8CF066148 (journee_id), INDEX IDX_6037F7D827B4FEBF (caisse_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ancrage_cloture ADD CONSTRAINT FK_6037F7D8CF066148 FOREIGN KEY (journee_id) REFERENCES journee (id)');
        $this->addSql('ALTER TABLE ancrage_cloture ADD CONSTRAINT FK_6037F7D827B4FEBF FOREIGN KEY (caisse_id) REFERENCES caisse (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ancrage_cloture DROP FOREIGN KEY FK_6037F7D8CF066148');
        $this->addSql('ALTER TABLE ancrage_cloture DROP FOREIGN KEY FK_6037F7D827B4FEBF');
        $this->addSql('DROP TABLE ancrage_cloture');
    }
}
