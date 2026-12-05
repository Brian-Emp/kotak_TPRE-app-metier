<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\LigneVente;
use App\Entity\Produit;
use App\Entity\Rayon;
use App\Entity\SessionCaisse;
use App\Entity\Vente;
use App\Enum\EtatSession;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeVente;
use App\Exception\RegleMetierException;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use App\Service\AnnulationVente;
use App\Service\Chainage;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class AnnulationVenteTest extends TestCase
{
    private Caisse $caisse;
    private SessionCaisse $session;

    protected function setUp(): void
    {
        $boutique = new Boutique();
        $boutique->setNom('Maison Berthier Croix-Rousse');

        $this->caisse = new Caisse();
        $this->caisse->setLibelle('Caisse 1');
        $this->caisse->setActif(true);
        $this->caisse->setBoutique($boutique);

        $this->session = new SessionCaisse();
        $this->session->setCaisse($this->caisse);
        $this->session->setEtat(EtatSession::Ouverte);
    }

    private function creerVente(): Vente
    {
        $rayon = new Rayon();
        $rayon->setLibelle('Boulangerie-pâtisserie');
        $rayon->setBoutique($this->caisse->getBoutique());

        $produit = new Produit();
        $produit->setLibelle('Croissant au beurre');

        $vente = new Vente($this->session, 1, Chainage::CONDENSE_INITIAL, new \DateTimeImmutable(), TypeVente::Vente, ModeConsommation::AEmporter, MoyenPaiement::Especes, 240);
        new LigneVente($vente, $produit, 'Croissant au beurre', $rayon, 'Boulangerie-pâtisserie', 2, 120, 55, 240, 13);

        return $vente;
    }

    private function creerService(?Vente $annulationExistante, ?EntityManagerInterface $entityManager = null): AnnulationVente
    {
        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn($this->session);

        $venteRepository = $this->createStub(VenteRepository::class);
        $venteRepository->method('findAnnulationDe')->willReturn($annulationExistante);

        $venteRepository->method('findDerniereDeLaCaisse')->willReturn(null);

        return new AnnulationVente($entityManager ?? $this->creerEntityManager(), $sessionCaisseRepository, $venteRepository, new Chainage());
    }

    // la transaction exécute directement le travail demandé
    private function creerEntityManager(): EntityManagerInterface
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(fn(callable $travail) => $travail($entityManager));

        return $entityManager;
    }

    public function testRefusDUneDoubleAnnulation(): void
    {
        $vente = $this->creerVente();
        $dejaAnnulee = new Vente($this->session, 1, Chainage::CONDENSE_INITIAL, new \DateTimeImmutable(), TypeVente::Annulation, ModeConsommation::AEmporter, MoyenPaiement::Especes, -240, 'Erreur de saisie', $vente);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $service = $this->creerService($dejaAnnulee, $entityManager);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(409);
        $this->expectExceptionMessage('Cette vente est déjà annulée.');

        $service->annuler($this->caisse, $vente, 'Erreur de saisie');
    }

    public function testRefusSansMotif(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $service = $this->creerService(null, $entityManager);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(422);
        $this->expectExceptionMessage('Le motif de l\'annulation est obligatoire.');

        $service->annuler($this->caisse, $this->creerVente(), '   ');
    }

    public function testLignesInversees(): void
    {
        $vente = $this->creerVente();
        $service = $this->creerService(null);

        $annulation = $service->annuler($this->caisse, $vente, 'Client parti sans payer');

        $this->assertSame(TypeVente::Annulation, $annulation->getType());
        $this->assertSame($vente, $annulation->getVenteAnnulee());
        $this->assertSame('Client parti sans payer', $annulation->getMotif());
        $this->assertSame(-240, $annulation->getTotalTtc());
        $this->assertSame(MoyenPaiement::Especes, $annulation->getMoyenPaiement());

        $ligne = $annulation->getLignes()->first();
        $this->assertSame('Croissant au beurre', $ligne->getLibelle());
        $this->assertSame(-2, $ligne->getQuantite());
        $this->assertSame(120, $ligne->getPrixUnitaireTtc());
        $this->assertSame(55, $ligne->getTauxValeur());
        $this->assertSame(-240, $ligne->getMontantTtc());
        $this->assertSame(-13, $ligne->getMontantTva());

        // première écriture de la caisse dans ce test
        $this->assertSame(1, $annulation->getNumero());
        $this->assertSame(64, strlen($annulation->getCondense()));

        // la vente d'origine reste intacte
        $this->assertSame(240, $vente->getTotalTtc());
        $this->assertSame(2, $vente->getLignes()->first()->getQuantite());
    }
}
