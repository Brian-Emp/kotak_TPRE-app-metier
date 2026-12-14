<?php

namespace App\Tests\Entity;

use App\Entity\Organisation;
use App\Entity\Utilisateur;
use App\Enum\EtatOrganisation;
use PHPUnit\Framework\TestCase;

class UtilisateurTest extends TestCase
{
    private function creer(bool $actif, EtatOrganisation $etat): Utilisateur
    {
        $organisation = new Organisation();
        $organisation->setEtat($etat);

        return (new Utilisateur())
            ->setEmail('lea.fontaine@maison-berthier.test')
            ->setPassword('empreinte-du-mot-de-passe')
            ->setRoles(['ROLE_CAISSIER'])
            ->setActif($actif)
            ->setOrganisation($organisation);
    }

    // l'utilisateur gardé en session passe par serialize, comme entre deux requêtes
    private function enSession(): Utilisateur
    {
        return unserialize(serialize($this->creer(true, EtatOrganisation::Active)));
    }

    public function testUnCompteInchangeResteConnecte(): void
    {
        $this->assertTrue($this->enSession()->isEqualTo($this->creer(true, EtatOrganisation::Active)));
    }

    public function testUnCompteDesactiveEstDeconnecte(): void
    {
        $this->assertFalse($this->enSession()->isEqualTo($this->creer(false, EtatOrganisation::Active)));
    }

    public function testUneOrganisationSuspendueEstDeconnectee(): void
    {
        $this->assertFalse($this->enSession()->isEqualTo($this->creer(true, EtatOrganisation::Suspendue)));
    }
}
