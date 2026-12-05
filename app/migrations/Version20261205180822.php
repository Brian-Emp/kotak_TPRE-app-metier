<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261205180822 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-13 : index sur l\'état des sessions et sur la date des journées';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX journee_date_idx ON journee (date)');
        $this->addSql('CREATE INDEX session_caisse_etat_idx ON session_caisse (etat)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX journee_date_idx ON journee');
        $this->addSql('DROP INDEX session_caisse_etat_idx ON session_caisse');
    }
}
