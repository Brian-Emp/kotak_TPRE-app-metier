<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204091236 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE ligne_vente (id BINARY(16) NOT NULL, libelle VARCHAR(150) NOT NULL, rayon_libelle VARCHAR(100) NOT NULL, quantite INT NOT NULL, prix_unitaire_ttc INT NOT NULL, taux_valeur INT NOT NULL, montant_ttc INT NOT NULL, montant_tva INT NOT NULL, vente_id BINARY(16) NOT NULL, produit_id BINARY(16) NOT NULL, rayon_id BINARY(16) NOT NULL, INDEX IDX_8B26C07C7DC7170A (vente_id), INDEX IDX_8B26C07CF347EFB (produit_id), INDEX IDX_8B26C07CD3202E52 (rayon_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE mouvement_caisse (id BINARY(16) NOT NULL, horodatage DATETIME NOT NULL, type VARCHAR(20) NOT NULL, montant INT NOT NULL, motif VARCHAR(255) NOT NULL, session_id BINARY(16) NOT NULL, INDEX IDX_C8E3DDFE613FECDF (session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE vente (id BINARY(16) NOT NULL, horodatage DATETIME NOT NULL, type VARCHAR(20) NOT NULL, mode VARCHAR(20) NOT NULL, moyen_paiement VARCHAR(20) NOT NULL, total_ttc INT NOT NULL, motif VARCHAR(255) DEFAULT NULL, session_id BINARY(16) NOT NULL, vente_annulee_id BINARY(16) DEFAULT NULL, UNIQUE INDEX vente_annulee_unique (vente_annulee_id), INDEX IDX_888A2A4C613FECDF (session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ligne_vente ADD CONSTRAINT FK_8B26C07C7DC7170A FOREIGN KEY (vente_id) REFERENCES vente (id)');
        $this->addSql('ALTER TABLE ligne_vente ADD CONSTRAINT FK_8B26C07CF347EFB FOREIGN KEY (produit_id) REFERENCES produit (id)');
        $this->addSql('ALTER TABLE ligne_vente ADD CONSTRAINT FK_8B26C07CD3202E52 FOREIGN KEY (rayon_id) REFERENCES rayon (id)');
        $this->addSql('ALTER TABLE mouvement_caisse ADD CONSTRAINT FK_C8E3DDFE613FECDF FOREIGN KEY (session_id) REFERENCES session_caisse (id)');
        $this->addSql('ALTER TABLE vente ADD CONSTRAINT FK_888A2A4C613FECDF FOREIGN KEY (session_id) REFERENCES session_caisse (id)');
        $this->addSql('ALTER TABLE vente ADD CONSTRAINT FK_888A2A4C1DE0C0F3 FOREIGN KEY (vente_annulee_id) REFERENCES vente (id)');
        $this->addSql('ALTER TABLE caisse ADD jeton_api_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B2A353C88F45EC0B ON caisse (jeton_api_hash)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE ligne_vente DROP FOREIGN KEY FK_8B26C07C7DC7170A');
        $this->addSql('ALTER TABLE ligne_vente DROP FOREIGN KEY FK_8B26C07CF347EFB');
        $this->addSql('ALTER TABLE ligne_vente DROP FOREIGN KEY FK_8B26C07CD3202E52');
        $this->addSql('ALTER TABLE mouvement_caisse DROP FOREIGN KEY FK_C8E3DDFE613FECDF');
        $this->addSql('ALTER TABLE vente DROP FOREIGN KEY FK_888A2A4C613FECDF');
        $this->addSql('ALTER TABLE vente DROP FOREIGN KEY FK_888A2A4C1DE0C0F3');
        $this->addSql('DROP TABLE ligne_vente');
        $this->addSql('DROP TABLE mouvement_caisse');
        $this->addSql('DROP TABLE vente');
        $this->addSql('DROP INDEX UNIQ_B2A353C88F45EC0B ON caisse');
        $this->addSql('ALTER TABLE caisse DROP jeton_api_hash');
    }
}
