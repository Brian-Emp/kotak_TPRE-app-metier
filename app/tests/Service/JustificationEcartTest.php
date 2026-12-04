<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Comptage;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use App\Repository\ComptageRepository;
use App\Service\JustificationEcart;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class JustificationEcartTest extends TestCase
{
    private Organisation $organisation;
    private Boutique $boutique;
    private Utilisateur $lea;
    private Utilisateur $julien;
    private Utilisateur $claire;

    protected function setUp(): void
    {
        $this->organisation = new Organisation();
        $this->boutique = new Boutique();
        $this->boutique->setOrganisation($this->organisation);
        $this->boutique->setSeuilEcart(500);

        $this->lea = $this->creerUtilisateur('Léa Fontaine', 'ROLE_CAISSIER', $this->boutique);
        $this->julien = $this->creerUtilisateur('Julien Mercier', 'ROLE_RESPONSABLE', $this->boutique);
        $this->claire = $this->creerUtilisateur('Claire Berthier', 'ROLE_GERANTE', null);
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

    // session bloquée de $titulaire, dont le comptage (manque de 8 €) a été déclaré par lui-même
    private function creerSessionBloquee(Utilisateur $titulaire): array
    {
        $caisse = new Caisse();
        $caisse->setLibelle('Caisse 1');
        $caisse->setBoutique($this->boutique);

        $session = new SessionCaisse();
        $session->setCaisse($caisse);
        $session->setUtilisateur($titulaire);
        $session->setEtat(EtatSession::Bloquee);

        $comptage = new Comptage($session, 20000, 19200, $titulaire, new \DateTimeImmutable());

        return [$session, $comptage];
    }

    private function creerService(Comptage $comptage): JustificationEcart
    {
        $comptageRepository = $this->createStub(ComptageRepository::class);
        $comptageRepository->method('findParSession')->willReturn($comptage);

        return new JustificationEcart($this->createStub(EntityManagerInterface::class), $comptageRepository);
    }

    public function testRefusDeLAuteurDuComptage(): void
    {
        [$session, $comptage] = $this->creerSessionBloquee($this->julien);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Vous ne pouvez pas justifier votre propre écart.');

        $this->creerService($comptage)->justifier($session, $this->julien, 'Erreur de rendu de monnaie');
    }

    public function testEcartDUnResponsableRefuseAUnAutreResponsable(): void
    {
        [$session, $comptage] = $this->creerSessionBloquee($this->julien);
        $autreResponsable = $this->creerUtilisateur('Nadia Roche', 'ROLE_RESPONSABLE', $this->boutique);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('L\'écart d\'un responsable ou d\'une gérante ne peut être justifié que par une gérante.');

        $this->creerService($comptage)->justifier($session, $autreResponsable, 'Erreur de rendu de monnaie');
    }

    public function testEcartDUnResponsableAccepteParLaGerante(): void
    {
        [$session, $comptage] = $this->creerSessionBloquee($this->julien);

        $this->creerService($comptage)->justifier($session, $this->claire, 'Billet de 10 € mal rendu');

        $this->assertSame(EtatSession::Cloturee, $session->getEtat());
        $this->assertSame($this->claire, $comptage->getJustifiePar());
    }

    public function testRefusSansMotif(): void
    {
        [$session, $comptage] = $this->creerSessionBloquee($this->lea);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(422);
        $this->expectExceptionMessage('Le motif de la justification est obligatoire.');

        $this->creerService($comptage)->justifier($session, $this->julien, '   ');
    }

    public function testRefusSiLaSessionNEstPasBloquee(): void
    {
        [$session, $comptage] = $this->creerSessionBloquee($this->lea);
        $session->setEtat(EtatSession::Comptee);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(409);

        $this->creerService($comptage)->justifier($session, $this->julien, 'Erreur de rendu de monnaie');
    }

    public function testJustificationReussie(): void
    {
        [$session, $comptage] = $this->creerSessionBloquee($this->lea);

        $this->creerService($comptage)->justifier($session, $this->julien, '  Erreur de rendu de monnaie  ');

        $this->assertSame(EtatSession::Cloturee, $session->getEtat());
        $this->assertNotNull($session->getClotureeLe());
        $this->assertSame($this->julien, $comptage->getJustifiePar());
        $this->assertSame('Erreur de rendu de monnaie', $comptage->getMotif());
        $this->assertNotNull($comptage->getJustifieLe());
        $this->assertSame(800, $comptage->getEcart());
    }
}
