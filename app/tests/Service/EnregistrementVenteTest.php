<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\CategorieFiscale;
use App\Entity\Produit;
use App\Entity\Rayon;
use App\Entity\RegleTaux;
use App\Entity\SessionCaisse;
use App\Entity\TauxTva;
use App\Entity\Vente;
use App\Enum\EtatSession;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Exception\RegleMetierException;
use App\Repository\ProduitRepository;
use App\Repository\RegleTauxRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use App\Service\CalculTva;
use App\Service\Chainage;
use App\Service\EnregistrementVente;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

class EnregistrementVenteTest extends TestCase
{
    private Caisse $caisse;
    private Rayon $rayon;
    private CategorieFiscale $viennoiserie;
    private array $produitsParId = [];
    private ?Vente $derniereVente = null;

    protected function setUp(): void
    {
        $boutique = new Boutique();
        $boutique->setNom('Maison Berthier Croix-Rousse');

        $this->caisse = new Caisse();
        $this->caisse->setLibelle('Caisse 1');
        $this->caisse->setActif(true);
        $this->caisse->setBoutique($boutique);

        $this->rayon = new Rayon();
        $this->rayon->setLibelle('Boulangerie-pâtisserie');
        $this->rayon->setBoutique($boutique);

        $this->viennoiserie = new CategorieFiscale();
        $this->viennoiserie->setLibelle('Pain et viennoiserie');
    }

    private function creerProduit(string $libelle, int $prix): string
    {
        $produit = new Produit();
        $produit->setLibelle($libelle);
        $produit->setPrixTtc($prix);
        $produit->setActif(true);
        $produit->setRayon($this->rayon);
        $produit->setCategorieFiscale($this->viennoiserie);

        $id = Uuid::v7()->toRfc4122();
        $this->produitsParId[$id] = $produit;

        return $id;
    }

    private function creerRegle(int $valeur): RegleTaux
    {
        $taux = new TauxTva();
        $taux->setValeur($valeur);

        $regle = new RegleTaux();
        $regle->setTaux($taux);

        return $regle;
    }

    private function creerService(?SessionCaisse $sessionOuverte, ?EntityManagerInterface $entityManager = null): EnregistrementVente
    {
        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn($sessionOuverte);

        $produitRepository = $this->createStub(ProduitRepository::class);
        $produitRepository->method('find')->willReturnCallback(fn(Uuid $id) => $this->produitsParId[$id->toRfc4122()] ?? null);

        // viennoiserie : 5,5 % à emporter, 10 % sur place
        $regleTauxRepository = $this->createStub(RegleTauxRepository::class);
        $regleTauxRepository->method('findPourCategorieEtMode')->willReturnCallback(
            fn(CategorieFiscale $categorie, ModeConsommation $mode) => $mode === ModeConsommation::AEmporter ? $this->creerRegle(55) : $this->creerRegle(100)
        );

        // la dernière vente de la caisse est celle enregistrée juste avant dans le test
        $venteRepository = $this->createStub(VenteRepository::class);
        $venteRepository->method('findDerniereDeLaCaisse')->willReturnCallback(fn() => $this->derniereVente);

        if ($entityManager === null) {
            $entityManager = $this->createStub(EntityManagerInterface::class);
        }
        $entityManager->method('wrapInTransaction')->willReturnCallback(function (callable $travail) use ($entityManager) {
            return $this->derniereVente = $travail($entityManager);
        });

        return new EnregistrementVente(
            $entityManager,
            $sessionCaisseRepository,
            $produitRepository,
            $regleTauxRepository,
            new CalculTva(),
            $venteRepository,
            new Chainage(),
        );
    }

    private function creerSessionOuverte(): SessionCaisse
    {
        $session = new SessionCaisse();
        $session->setCaisse($this->caisse);
        $session->setEtat(EtatSession::Ouverte);

        return $session;
    }

    public function testRefusSansSessionOuverte(): void
    {
        $croissant = $this->creerProduit('Croissant au beurre', 120);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $service = $this->creerService(null, $entityManager);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(409);
        $this->expectExceptionMessage('Aucune session ouverte sur la caisse Caisse 1.');

        $service->enregistrer($this->caisse, ModeConsommation::AEmporter, MoyenPaiement::Especes, [[$croissant, 1]]);
    }

    public function testMemeProduitAEmporterPuisSurPlaceDonneDeuxTauxDifferents(): void
    {
        $croissant = $this->creerProduit('Croissant au beurre', 120);
        $service = $this->creerService($this->creerSessionOuverte());

        $aEmporter = $service->enregistrer($this->caisse, ModeConsommation::AEmporter, MoyenPaiement::Especes, [[$croissant, 1]]);
        $surPlace = $service->enregistrer($this->caisse, ModeConsommation::SurPlace, MoyenPaiement::Especes, [[$croissant, 1]]);

        $ligneAEmporter = $aEmporter->getLignes()->first();
        $ligneSurPlace = $surPlace->getLignes()->first();

        $this->assertSame(55, $ligneAEmporter->getTauxValeur());
        $this->assertSame(6, $ligneAEmporter->getMontantTva());
        $this->assertSame(100, $ligneSurPlace->getTauxValeur());
        $this->assertSame(11, $ligneSurPlace->getMontantTva());
    }

    public function testPrixEtLibelleRecopies(): void
    {
        $croissant = $this->creerProduit('Croissant au beurre', 120);
        $service = $this->creerService($this->creerSessionOuverte());

        $vente = $service->enregistrer($this->caisse, ModeConsommation::AEmporter, MoyenPaiement::Carte, [[$croissant, 2]]);

        // le catalogue change après la vente
        $this->produitsParId[$croissant]->setPrixTtc(150);
        $this->produitsParId[$croissant]->setLibelle('Croissant pur beurre');

        $ligne = $vente->getLignes()->first();
        $this->assertSame('Croissant au beurre', $ligne->getLibelle());
        $this->assertSame(120, $ligne->getPrixUnitaireTtc());
        $this->assertSame(240, $ligne->getMontantTtc());
        $this->assertSame('Boulangerie-pâtisserie', $ligne->getRayonLibelle());
    }

    public function testTotalEgalALaSommeDesLignes(): void
    {
        $croissant = $this->creerProduit('Croissant au beurre', 120);
        $baguette = $this->creerProduit('Baguette tradition', 130);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('persist');
        $entityManager->expects($this->once())->method('flush');

        $service = $this->creerService($this->creerSessionOuverte(), $entityManager);
        $vente = $service->enregistrer($this->caisse, ModeConsommation::AEmporter, MoyenPaiement::Especes, [[$croissant, 2], [$baguette, 3]]);

        $somme = 0;
        foreach ($vente->getLignes() as $ligne) {
            $somme += $ligne->getMontantTtc();
        }

        $this->assertCount(2, $vente->getLignes());
        $this->assertSame(630, $vente->getTotalTtc());
        $this->assertSame($somme, $vente->getTotalTtc());
    }

    public function testLesVentesSeChainent(): void
    {
        $croissant = $this->creerProduit('Croissant au beurre', 120);
        $service = $this->creerService($this->creerSessionOuverte());

        $premiere = $service->enregistrer($this->caisse, ModeConsommation::AEmporter, MoyenPaiement::Especes, [[$croissant, 1]]);
        $seconde = $service->enregistrer($this->caisse, ModeConsommation::AEmporter, MoyenPaiement::Especes, [[$croissant, 1]]);

        $this->assertSame(1, $premiere->getNumero());
        $this->assertSame(Chainage::CONDENSE_INITIAL, $premiere->getCondensePrecedent());
        $this->assertSame(2, $seconde->getNumero());
        $this->assertSame($premiere->getCondense(), $seconde->getCondensePrecedent());
        $this->assertSame((new Chainage())->condenseVente($seconde), $seconde->getCondense());
        $this->assertSame($this->caisse, $seconde->getCaisse());
    }
}
