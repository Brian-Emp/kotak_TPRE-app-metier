<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261203204537 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE journee (id BINARY(16) NOT NULL, date DATE NOT NULL, etat VARCHAR(20) NOT NULL, total_ttc INT DEFAULT NULL, cloturee_le DATETIME DEFAULT NULL, boutique_id BINARY(16) NOT NULL, cloturee_par_id BINARY(16) DEFAULT NULL, UNIQUE INDEX journee_unique (boutique_id, date), INDEX IDX_DC179AEDAB677BE6 (boutique_id), INDEX IDX_DC179AEDFD9AF8EE (cloturee_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE session_caisse (id BINARY(16) NOT NULL, ouverte_le DATETIME NOT NULL, fond_initial INT NOT NULL, etat VARCHAR(20) NOT NULL, cloturee_le DATETIME DEFAULT NULL, caisse_ouverte BINARY(16) GENERATED ALWAYS AS (IF(etat = \'ouverte\', caisse_id, NULL)) STORED, utilisateur_ouvert BINARY(16) GENERATED ALWAYS AS (IF(etat = \'ouverte\', utilisateur_id, NULL)) STORED, caisse_id BINARY(16) NOT NULL, utilisateur_id BINARY(16) NOT NULL, journee_id BINARY(16) NOT NULL, UNIQUE INDEX session_caisse_ouverte_unique (caisse_ouverte), UNIQUE INDEX session_utilisateur_ouvert_unique (utilisateur_ouvert), INDEX IDX_DDC8599127B4FEBF (caisse_id), INDEX IDX_DDC85991FB88E14F (utilisateur_id), INDEX IDX_DDC85991CF066148 (journee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE journee ADD CONSTRAINT FK_DC179AEDAB677BE6 FOREIGN KEY (boutique_id) REFERENCES boutique (id)');
        $this->addSql('ALTER TABLE journee ADD CONSTRAINT FK_DC179AEDFD9AF8EE FOREIGN KEY (cloturee_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE session_caisse ADD CONSTRAINT FK_DDC8599127B4FEBF FOREIGN KEY (caisse_id) REFERENCES caisse (id)');
        $this->addSql('ALTER TABLE session_caisse ADD CONSTRAINT FK_DDC85991FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE session_caisse ADD CONSTRAINT FK_DDC85991CF066148 FOREIGN KEY (journee_id) REFERENCES journee (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE journee DROP FOREIGN KEY FK_DC179AEDAB677BE6');
        $this->addSql('ALTER TABLE journee DROP FOREIGN KEY FK_DC179AEDFD9AF8EE');
        $this->addSql('ALTER TABLE session_caisse DROP FOREIGN KEY FK_DDC8599127B4FEBF');
        $this->addSql('ALTER TABLE session_caisse DROP FOREIGN KEY FK_DDC85991FB88E14F');
        $this->addSql('ALTER TABLE session_caisse DROP FOREIGN KEY FK_DDC85991CF066148');
        $this->addSql('DROP TABLE journee');
        $this->addSql('DROP TABLE session_caisse');
    }
}
