<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261205171606 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F-12 : chaînage des ventes et des mouvements par caisse (numéro et condensés)';
    }

    // les écritures existantes n'ont ni numéro ni condensé : on ne les complète pas après coup
    public function preUp(Schema $schema): void
    {
        foreach (['vente', 'ligne_vente', 'mouvement_caisse'] as $table) {
            $nombre = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table);
            $this->abortIf(
                $nombre > 0,
                sprintf('La table %s contient %d ligne(s). Cette migration demande un journal vide : lancez scripts/reinitialiser-demo.sh.', $table, $nombre)
            );
        }
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mouvement_caisse ADD numero INT NOT NULL, ADD condense_precedent VARCHAR(64) NOT NULL, ADD condense VARCHAR(64) NOT NULL, ADD caisse_id BINARY(16) NOT NULL');
        $this->addSql('ALTER TABLE mouvement_caisse ADD CONSTRAINT FK_C8E3DDFE27B4FEBF FOREIGN KEY (caisse_id) REFERENCES caisse (id)');
        $this->addSql('CREATE UNIQUE INDEX mouvement_caisse_numero_unique ON mouvement_caisse (caisse_id, numero)');
        $this->addSql('CREATE INDEX IDX_C8E3DDFE27B4FEBF ON mouvement_caisse (caisse_id)');
        $this->addSql('ALTER TABLE vente ADD numero INT NOT NULL, ADD condense_precedent VARCHAR(64) NOT NULL, ADD condense VARCHAR(64) NOT NULL, ADD caisse_id BINARY(16) NOT NULL');
        $this->addSql('ALTER TABLE vente ADD CONSTRAINT FK_888A2A4C27B4FEBF FOREIGN KEY (caisse_id) REFERENCES caisse (id)');
        $this->addSql('CREATE UNIQUE INDEX vente_caisse_numero_unique ON vente (caisse_id, numero)');
        $this->addSql('CREATE INDEX IDX_888A2A4C27B4FEBF ON vente (caisse_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mouvement_caisse DROP FOREIGN KEY FK_C8E3DDFE27B4FEBF');
        $this->addSql('DROP INDEX mouvement_caisse_numero_unique ON mouvement_caisse');
        $this->addSql('DROP INDEX IDX_C8E3DDFE27B4FEBF ON mouvement_caisse');
        $this->addSql('ALTER TABLE mouvement_caisse DROP numero, DROP condense_precedent, DROP condense, DROP caisse_id');
        $this->addSql('ALTER TABLE vente DROP FOREIGN KEY FK_888A2A4C27B4FEBF');
        $this->addSql('DROP INDEX vente_caisse_numero_unique ON vente');
        $this->addSql('DROP INDEX IDX_888A2A4C27B4FEBF ON vente');
        $this->addSql('ALTER TABLE vente DROP numero, DROP condense_precedent, DROP condense, DROP caisse_id');
    }
}
