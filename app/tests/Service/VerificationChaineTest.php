<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\MouvementCaisse;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Vente;
use App\Enum\ChaineJournal;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeMouvement;
use App\Enum\TypeVente;
use App\Repository\AncrageClotureRepository;
use App\Repository\CaisseRepository;
use App\Repository\MouvementCaisseRepository;
use App\Repository\VenteRepository;
use App\Service\Chainage;
use App\Service\VerificationChaine;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class VerificationChaineTest extends TestCase
{
    private SessionCaisse $session;
    private Chainage $chainage;

    protected function setUp(): void
    {
        $boutique = new Boutique();
        $boutique->setNom('Croix-Rousse');

        $caisse = new Caisse();
        $caisse->setLibelle('Caisse 1');
        $caisse->setBoutique($boutique);

        $this->session = new SessionCaisse();
        $this->session->setCaisse($caisse);

        $this->chainage = new Chainage();
    }

    // vente correctement chaînée derrière $precedente
    private function vente(int $numero, ?Vente $precedente, int $total = 500): Vente
    {
        $vente = $this->venteNonScellee($numero, $precedente, $total);
        $vente->sceller($this->chainage->condenseVente($vente));

        return $vente;
    }

    private function venteNonScellee(int $numero, ?Vente $precedente, int $total): Vente
    {
        return new Vente(
            $this->session,
            $numero,
            $precedente?->getCondense() ?? Chainage::CONDENSE_INITIAL,
            new \DateTimeImmutable('2026-12-05 10:00:0' . $numero),
            TypeVente::Vente,
            ModeConsommation::AEmporter,
            MoyenPaiement::Especes,
            $total,
        );
    }

    private function mouvement(int $numero, ?MouvementCaisse $precedent): MouvementCaisse
    {
        $mouvement = new MouvementCaisse($this->session, $numero, $precedent?->getCondense() ?? Chainage::CONDENSE_INITIAL, new \DateTimeImmutable('2026-12-05 11:00:00'), TypeMouvement::Appoint, 1000 * $numero, 'Monnaie');
        $mouvement->sceller($this->chainage->condenseMouvement($mouvement));

        return $mouvement;
    }

    private function verifier(array $ventes, array $mouvements = [], array $ancrages = []): array
    {
        $caisseRepository = $this->createStub(CaisseRepository::class);
        $caisseRepository->method('findByOrganisation')->willReturn([$this->session->getCaisse()]);

        $venteRepository = $this->createStub(VenteRepository::class);
        $venteRepository->method('parcourirLaChaine')->willReturn($ventes);

        $mouvementCaisseRepository = $this->createStub(MouvementCaisseRepository::class);
        $mouvementCaisseRepository->method('parcourirLaChaine')->willReturn($mouvements);

        $ancrageClotureRepository = $this->createStub(AncrageClotureRepository::class);
        $ancrageClotureRepository->method('findParCaisseEtChaine')->willReturnCallback(fn($caisse, ChaineJournal $chaine) => $ancrages[$chaine->value] ?? []);

        $service = new VerificationChaine(
            $this->createStub(EntityManagerInterface::class),
            $caisseRepository,
            $venteRepository,
            $mouvementCaisseRepository,
            $ancrageClotureRepository,
            $this->chainage,
        );

        return $service->verifier(new Organisation());
    }

    private function ancrage(int $numero, string $condense): array
    {
        return ['numero' => $numero, 'condense' => $condense, 'date' => new \DateTimeImmutable('2026-12-05')];
    }

    public function testChaineIntacte(): void
    {
        $v1 = $this->vente(1, null);
        $v2 = $this->vente(2, $v1);
        $v3 = $this->vente(3, $v2);
        $m1 = $this->mouvement(1, null);
        $m2 = $this->mouvement(2, $m1);

        $resultat = $this->verifier([$v1, $v2, $v3], [$m1, $m2], [
            'ventes' => [$this->ancrage(3, $v3->getCondense())],
            'mouvements' => [$this->ancrage(2, $m2->getCondense())],
        ]);

        $this->assertSame(5, $resultat['controlees']);
        $this->assertSame([], $resultat['anomalies']);
    }

    public function testContenuModifie(): void
    {
        $v1 = $this->vente(1, null);
        $v2 = $this->vente(2, $v1);
        $v3 = $this->vente(3, $v2);

        // total changé directement en base : le condensé enregistré reste l'ancien
        $v2Modifiee = $this->venteNonScellee(2, $v1, 9900);
        $v2Modifiee->sceller($v2->getCondense());

        $anomalies = $this->verifier([$v1, $v2Modifiee, $v3])['anomalies'];

        $this->assertCount(1, $anomalies);
        $this->assertSame(VerificationChaine::CONTENU_MODIFIE, $anomalies[0]['type']);
        $this->assertSame(2, $anomalies[0]['numero']);
        $this->assertSame('ventes', $anomalies[0]['chaine']);
        $this->assertSame('Croix-Rousse - Caisse 1', $anomalies[0]['caisse']);
        $this->assertSame('05/12/2026 10:00:02', $anomalies[0]['horodatage']);
    }

    public function testTrouDansLesNumeros(): void
    {
        $m1 = $this->mouvement(1, null);
        $m2 = $this->mouvement(2, $m1);
        $m3 = $this->mouvement(3, $m2);

        $anomalies = $this->verifier([], [$m1, $m3])['anomalies'];

        $this->assertCount(1, $anomalies);
        $this->assertSame(VerificationChaine::MANQUANTE, $anomalies[0]['type']);
        $this->assertSame('mouvements', $anomalies[0]['chaine']);
        $this->assertSame(3, $anomalies[0]['numero']);
        $this->assertSame('le numéro 2 est absent avant cette écriture', $anomalies[0]['detail']);
    }

    public function testMaillonRompu(): void
    {
        $v1 = $this->vente(1, null);
        $autre = $this->vente(1, null, 700);
        // la vente 2 a été chaînée derrière une autre vente que la vente 1 enregistrée
        $v2 = $this->vente(2, $autre);

        $anomalies = $this->verifier([$v1, $v2])['anomalies'];

        $this->assertCount(1, $anomalies);
        $this->assertSame(VerificationChaine::MAILLON_ROMPU, $anomalies[0]['type']);
        $this->assertSame(2, $anomalies[0]['numero']);
    }

    public function testDerniereEcritureSupprimeeApresLaCloture(): void
    {
        $m1 = $this->mouvement(1, null);
        $m2 = $this->mouvement(2, $m1);
        $m3 = $this->mouvement(3, $m2);

        // la clôture a relevé le mouvement 3, qui a disparu depuis : le reste de la chaîne est cohérent
        $anomalies = $this->verifier([], [$m1, $m2], ['mouvements' => [$this->ancrage(3, $m3->getCondense())]])['anomalies'];

        $this->assertCount(1, $anomalies);
        $this->assertSame(VerificationChaine::FIN_DIFFERENTE, $anomalies[0]['type']);
        $this->assertSame(3, $anomalies[0]['numero']);
        $this->assertNull($anomalies[0]['id']);
        $this->assertSame('l\'écriture relevée à la clôture du 05/12/2026 n\'existe plus', $anomalies[0]['detail']);
    }

    public function testEcritureAncreeRemplacee(): void
    {
        $v1 = $this->vente(1, null);
        $v2 = $this->vente(2, $v1);

        $anomalies = $this->verifier([$v1, $v2], [], ['ventes' => [$this->ancrage(2, str_repeat('c', 64))]])['anomalies'];

        $this->assertCount(1, $anomalies);
        $this->assertSame(VerificationChaine::FIN_DIFFERENTE, $anomalies[0]['type']);
        $this->assertSame(2, $anomalies[0]['numero']);
    }
}
