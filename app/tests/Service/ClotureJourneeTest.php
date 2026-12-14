<?php

namespace App\Tests\Service;

use App\Entity\AncrageCloture;
use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\MouvementCaisse;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Entity\Vente;
use App\Entity\VentilationJournee;
use App\Enum\ChaineJournal;
use App\Enum\EtatJournee;
use App\Enum\EtatSession;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeMouvement;
use App\Enum\TypeVente;
use App\Enum\TypeVentilation;
use App\Exception\RegleMetierException;
use App\Repository\MouvementCaisseRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use App\Service\Chainage;
use App\Service\ClotureJournee;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class ClotureJourneeTest extends TestCase
{
    private Journee $journee;
    private Utilisateur $julien;

    protected function setUp(): void
    {
        $boutique = new Boutique();
        $boutique->setNom('Maison Berthier Croix-Rousse');

        $this->journee = new Journee();
        $this->journee->setBoutique($boutique);
        $this->journee->setDate(new \DateTimeImmutable('today'));

        $this->julien = new Utilisateur();
        $this->julien->setNom('Julien Mercier');
    }

    private function creerSession(string $caisse, string $caissier, EtatSession $etat): SessionCaisse
    {
        $laCaisse = new Caisse();
        $laCaisse->setLibelle($caisse);

        $utilisateur = new Utilisateur();
        $utilisateur->setNom($caissier);

        $session = new SessionCaisse();
        $session->setCaisse($laCaisse);
        $session->setUtilisateur($utilisateur);
        $session->setJournee($this->journee);
        $session->setEtat($etat);

        return $session;
    }

    // journal simulé : à 5,5 %, 12,60 € de ventes puis une annulation de 2,60 €, soit 10,00 € net ; à 10 %, 5,00 €
    private function creerService(array $sessions, int $totalVentes, int $totalLignes, EntityManagerInterface $entityManager, ?Vente $derniereVente = null, ?MouvementCaisse $dernierMouvement = null): ClotureJournee
    {
        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findParJournee')->willReturn($sessions);

        // les requêtes groupées renvoient des chaînes, comme MySQL
        $venteRepository = $this->createStub(VenteRepository::class);
        $venteRepository->method('totalParJournee')->willReturn($totalVentes);
        $venteRepository->method('totalLignesParJournee')->willReturn($totalLignes);
        $venteRepository->method('ventilationParTaux')->willReturn([
            ['taux' => 55, 'ttc' => '1000', 'tva' => '52'],
            ['taux' => 100, 'ttc' => '500', 'tva' => '45'],
        ]);
        $venteRepository->method('ventilationParRayon')->willReturn([
            ['rayon' => 'Boulangerie-pâtisserie', 'ttc' => '1000', 'tva' => '52'],
            ['rayon' => 'Coin café', 'ttc' => '500', 'tva' => '45'],
        ]);

        $venteRepository->method('findDerniereDeLaCaisse')->willReturn($derniereVente);

        $mouvementCaisseRepository = $this->createStub(MouvementCaisseRepository::class);
        $mouvementCaisseRepository->method('findDerniereDeLaCaisse')->willReturn($dernierMouvement);

        return new ClotureJournee($entityManager, $sessionCaisseRepository, $venteRepository, $mouvementCaisseRepository);
    }

    public function testRefusSiUneSessionNEstPasCloturee(): void
    {
        $sessions = [
            $this->creerSession('Caisse 1', 'Léa Fontaine', EtatSession::Bloquee),
            $this->creerSession('Caisse 2', 'Hugo Lambert', EtatSession::Ouverte),
            $this->creerSession('Caisse 3', 'Inès Perrin', EtatSession::Cloturee),
        ];

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(409);
        $this->expectExceptionMessage('Clôture impossible : Caisse 1 (Léa Fontaine) est bloquée, Caisse 2 (Hugo Lambert) est ouverte.');

        $this->creerService($sessions, 1500, 1500, $entityManager)->cloturer($this->journee, $this->julien);
    }

    public function testRefusDUneJourneeDejaCloturee(): void
    {
        $this->journee->cloturer($this->julien, 1500, new \DateTimeImmutable());

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Cette journée est déjà clôturée.');

        $this->creerService([], 1500, 1500, $entityManager)->cloturer($this->journee, $this->julien);
    }

    public function testVentilationParTauxEtParRayon(): void
    {
        $enregistrees = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->exactly(4))
            ->method('persist')
            ->willReturnCallback(function (VentilationJournee $ventilation) use (&$enregistrees) {
                $enregistrees[] = $ventilation;
            });
        $entityManager->expects($this->once())->method('flush');

        $sessions = [$this->creerSession('Caisse 1', 'Léa Fontaine', EtatSession::Cloturee)];
        $this->creerService($sessions, 1500, 1500, $entityManager)->cloturer($this->journee, $this->julien);

        [$reduit, $intermediaire, $boulangerie, $cafe] = $enregistrees;

        $this->assertSame(TypeVentilation::Taux, $reduit->getType());
        $this->assertSame('5,5 %', $reduit->getLibelle());
        $this->assertSame(55, $reduit->getTauxValeur());
        $this->assertSame(1000, $reduit->getMontantTtc());
        $this->assertSame(52, $reduit->getMontantTva());
        $this->assertSame(948, $reduit->getMontantHt());

        $this->assertSame('10 %', $intermediaire->getLibelle());
        $this->assertSame(455, $intermediaire->getMontantHt());

        $this->assertSame(TypeVentilation::Rayon, $boulangerie->getType());
        $this->assertSame('Boulangerie-pâtisserie', $boulangerie->getLibelle());
        $this->assertNull($boulangerie->getTauxValeur());
        $this->assertSame(1000, $boulangerie->getMontantTtc());
        $this->assertSame('Coin café', $cafe->getLibelle());
        $this->assertSame(500, $cafe->getMontantTtc());

        $this->assertSame(EtatJournee::Cloturee, $this->journee->getEtat());
        $this->assertSame($this->julien, $this->journee->getClotureePar());
        $this->assertNotNull($this->journee->getClotureeLe());
    }

    public function testTotalEgalALaSommeDesLignes(): void
    {
        $enregistrees = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (VentilationJournee $ventilation) use (&$enregistrees) {
            $enregistrees[] = $ventilation;
        });

        $this->creerService([], 1500, 1500, $entityManager)->cloturer($this->journee, $this->julien);

        $sommeTaux = 0;
        $sommeRayons = 0;
        foreach ($enregistrees as $ventilation) {
            if ($ventilation->getType() === TypeVentilation::Taux) {
                $sommeTaux += $ventilation->getMontantTtc();
            } else {
                $sommeRayons += $ventilation->getMontantTtc();
            }
        }

        $this->assertSame(1500, $this->journee->getTotalTtc());
        $this->assertSame($this->journee->getTotalTtc(), $sommeTaux);
        $this->assertSame($this->journee->getTotalTtc(), $sommeRayons);
    }

    public function testRefusEnCasDIncoherenceEntreLignesEtTotaux(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Clôture impossible : le journal est incohérent (total des ventes 1500 centimes, total des lignes 1400 centimes).');

        try {
            $this->creerService([], 1500, 1400, $entityManager)->cloturer($this->journee, $this->julien);
        } finally {
            $this->assertSame(EtatJournee::Ouverte, $this->journee->getEtat());
        }
    }

    public function testAncrageDeLaFinDeChaqueChaine(): void
    {
        $session = $this->creerSession('Caisse 1', 'Léa Fontaine', EtatSession::Cloturee);

        $vente = new Vente($session, 42, Chainage::CONDENSE_INITIAL, new \DateTimeImmutable(), TypeVente::Vente, ModeConsommation::AEmporter, MoyenPaiement::Especes, 120);
        $vente->sceller(str_repeat('a', 64));
        $mouvement = new MouvementCaisse($session, 3, Chainage::CONDENSE_INITIAL, new \DateTimeImmutable(), TypeMouvement::Appoint, 2000, 'Monnaie');
        $mouvement->sceller(str_repeat('b', 64));

        $ancrages = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $objet) use (&$ancrages) {
            if ($objet instanceof AncrageCloture) {
                $ancrages[] = $objet;
            }
        });

        $this->creerService([$session], 1500, 1500, $entityManager, $vente, $mouvement)->cloturer($this->journee, $this->julien);

        $this->assertCount(2, $ancrages);
        $this->assertSame(ChaineJournal::Ventes, $ancrages[0]->getChaine());
        $this->assertSame(42, $ancrages[0]->getDernierNumero());
        $this->assertSame(str_repeat('a', 64), $ancrages[0]->getDernierCondense());
        $this->assertSame(ChaineJournal::Mouvements, $ancrages[1]->getChaine());
        $this->assertSame(3, $ancrages[1]->getDernierNumero());
        $this->assertSame($session->getCaisse(), $ancrages[1]->getCaisse());
        $this->assertSame($this->journee, $ancrages[1]->getJournee());
    }
}
