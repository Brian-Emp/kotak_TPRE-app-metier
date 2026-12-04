<?php

namespace App\Tests\Security;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Security\Voter\OrganisationVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class OrganisationVoterTest extends TestCase
{
    private Organisation $organisation;
    private Boutique $croixRousse;
    private Boutique $villeurbanne;

    protected function setUp(): void
    {
        $this->organisation = new Organisation();

        $this->croixRousse = new Boutique();
        $this->croixRousse->setOrganisation($this->organisation);

        $this->villeurbanne = new Boutique();
        $this->villeurbanne->setOrganisation($this->organisation);
    }

    private function creerUtilisateur(string $role, ?Boutique $boutique): Utilisateur
    {
        $utilisateur = new Utilisateur();
        $utilisateur->setRoles([$role]);
        $utilisateur->setOrganisation($this->organisation);
        $utilisateur->setBoutique($boutique);

        return $utilisateur;
    }

    private function creerSession(Boutique $boutique): SessionCaisse
    {
        $caisse = new Caisse();
        $caisse->setBoutique($boutique);

        $session = new SessionCaisse();
        $session->setCaisse($caisse);

        return $session;
    }

    private function voter(Utilisateur $utilisateur, mixed $objet): int
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($utilisateur);

        return (new OrganisationVoter())->vote($token, $objet, [OrganisationVoter::ACCES]);
    }

    public function testResponsableRefuseSurUneSessionDUneAutreBoutique(): void
    {
        $julien = $this->creerUtilisateur('ROLE_RESPONSABLE', $this->croixRousse);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter($julien, $this->creerSession($this->villeurbanne)));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter($julien, $this->creerSession($this->croixRousse)));
    }

    public function testGeranteAccepteeSurLesDeuxBoutiques(): void
    {
        $claire = $this->creerUtilisateur('ROLE_GERANTE', null);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter($claire, $this->creerSession($this->croixRousse)));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter($claire, $this->creerSession($this->villeurbanne)));
    }

    public function testAutreOrganisationRefusee(): void
    {
        $autreBoutique = new Boutique();
        $autreBoutique->setOrganisation(new Organisation());
        $claire = $this->creerUtilisateur('ROLE_GERANTE', null);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter($claire, $this->creerSession($autreBoutique)));
    }

    public function testUtilisateurSansBoutiqueRefuseAUnResponsable(): void
    {
        $julien = $this->creerUtilisateur('ROLE_RESPONSABLE', $this->croixRousse);
        $comptable = $this->creerUtilisateur('ROLE_COMPTABLE', null);
        $claire = $this->creerUtilisateur('ROLE_GERANTE', null);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter($julien, $comptable));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voter($claire, $comptable));
    }
}
