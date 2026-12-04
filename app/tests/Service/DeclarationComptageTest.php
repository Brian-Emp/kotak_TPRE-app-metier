<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use App\Service\CalculTheorique;
use App\Service\DeclarationComptage;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class DeclarationComptageTest extends TestCase
{
    private Organisation $organisation;
    private Boutique $boutique;
    private Utilisateur $lea;
    private SessionCaisse $session;
    private int $theoriqueCourant = 20000;

    protected function setUp(): void
    {
        $this->organisation = new Organisation();

        // seuil d'écart de 5,00 €
        $this->boutique = new Boutique();
        $this->boutique->setOrganisation($this->organisation);
        $this->boutique->setSeuilEcart(500);

        $caisse = new Caisse();
        $caisse->setLibelle('Caisse 1');
        $caisse->setBoutique($this->boutique);

        $this->lea = $this->creerUtilisateur('Léa Fontaine', 'ROLE_CAISSIER', $this->boutique);

        $this->session = new SessionCaisse();
        $this->session->setCaisse($caisse);
        $this->session->setUtilisateur($this->lea);
        $this->session->setEtat(EtatSession::Ouverte);
    }

    private function creerUtilisateur(string $nom, string $role, ?Boutique $boutique): Utilisateur
    {
        $utilisateur = new Utilisateur();
        $utilisateur->setNom($nom);
        $utilisateur->setRoles([$role]);
        $utilisateur->setOrganisation($this->organisation);
        $utilisateur->setBoutique($boutique);

        return $utilisateur;
    }

    private function creerService(): DeclarationComptage
    {
        $calculTheorique = $this->createStub(CalculTheorique::class);
        $calculTheorique->method('theorique')->willReturnCallback(fn() => $this->theoriqueCourant);

        return new DeclarationComptage($this->createStub(EntityManagerInterface::class), $calculTheorique);
    }

    public function testEcartSousLeSeuilDonneUneSessionComptee(): void
    {
        $comptage = $this->creerService()->declarer($this->session, $this->lea, 19800);

        $this->assertSame(200, $comptage->getEcart());
        $this->assertSame(EtatSession::Comptee, $this->session->getEtat());
    }

    public function testManqueAuDessusDuSeuilBloqueLaSession(): void
    {
        // il manque 8,00 € dans le tiroir
        $comptage = $this->creerService()->declarer($this->session, $this->lea, 19200);

        $this->assertSame(800, $comptage->getEcart());
        $this->assertSame(EtatSession::Bloquee, $this->session->getEtat());
    }

    public function testExcedentAuDessusDuSeuilBloqueLaSession(): void
    {
        $comptage = $this->creerService()->declarer($this->session, $this->lea, 21000);

        $this->assertSame(-1000, $comptage->getEcart());
        $this->assertSame(EtatSession::Bloquee, $this->session->getEtat());
    }

    public function testEcartEgalAuSeuilNeBloquePas(): void
    {
        $comptage = $this->creerService()->declarer($this->session, $this->lea, 19500);

        $this->assertSame(500, $comptage->getEcart());
        $this->assertSame(EtatSession::Comptee, $this->session->getEtat());
    }

    public function testRefusSurUneSessionNonOuverte(): void
    {
        $this->session->setEtat(EtatSession::Comptee);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(409);

        $this->creerService()->declarer($this->session, $this->lea, 20000);
    }

    public function testRefusDUnAuteurNiTitulaireNiGerante(): void
    {
        $julien = $this->creerUtilisateur('Julien Mercier', 'ROLE_RESPONSABLE', $this->boutique);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('Seul le titulaire de la session ou une gérante peut déclarer le comptage.');

        $this->creerService()->declarer($this->session, $julien, 20000);
    }

    public function testLaGeranteDeLOrganisationPeutDeclarer(): void
    {
        $claire = $this->creerUtilisateur('Claire Berthier', 'ROLE_GERANTE', null);

        $comptage = $this->creerService()->declarer($this->session, $claire, 20000);

        $this->assertSame($claire, $comptage->getDeclarePar());
        $this->assertSame(0, $comptage->getEcart());
    }

    public function testLeTheoriqueEstFige(): void
    {
        $comptage = $this->creerService()->declarer($this->session, $this->lea, 19200);

        // de nouvelles opérations changeraient le théorique calculé, pas celui du comptage
        $this->theoriqueCourant = 30000;

        $this->assertSame(20000, $comptage->getTheorique());
        $this->assertSame(19200, $comptage->getCompte());
        $this->assertSame(800, $comptage->getEcart());
    }
}
