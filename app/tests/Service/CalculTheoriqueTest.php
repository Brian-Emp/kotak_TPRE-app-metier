<?php

namespace App\Tests\Service;

use App\Entity\Caisse;
use App\Entity\MouvementCaisse;
use App\Entity\SessionCaisse;
use App\Entity\Vente;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeMouvement;
use App\Enum\TypeVente;
use App\Repository\MouvementCaisseRepository;
use App\Repository\VenteRepository;
use App\Service\CalculTheorique;
use App\Service\Chainage;
use PHPUnit\Framework\TestCase;

class CalculTheoriqueTest extends TestCase
{
    private function vente(SessionCaisse $session, TypeVente $type, MoyenPaiement $paiement, int $total): Vente
    {
        return new Vente($session, 1, Chainage::CONDENSE_INITIAL, new \DateTimeImmutable(), $type, ModeConsommation::SurPlace, $paiement, $total);
    }

    private function creerService(array $ventes, array $mouvements): CalculTheorique
    {
        $venteRepository = $this->createStub(VenteRepository::class);
        $venteRepository->method('findParSession')->willReturn($ventes);

        $mouvementCaisseRepository = $this->createStub(MouvementCaisseRepository::class);
        $mouvementCaisseRepository->method('findParSession')->willReturn($mouvements);

        return new CalculTheorique($venteRepository, $mouvementCaisseRepository);
    }

    public function testSeulesLesEspecesComptent(): void
    {
        $session = new SessionCaisse();
        $session->setCaisse(new Caisse());
        $session->setFondInitial(10000);

        $service = $this->creerService([
            $this->vente($session, TypeVente::Vente, MoyenPaiement::Especes, 500),
            $this->vente($session, TypeVente::Vente, MoyenPaiement::Carte, 800),
            $this->vente($session, TypeVente::Vente, MoyenPaiement::TitreRestaurant, 700),
            $this->vente($session, TypeVente::Vente, MoyenPaiement::Especes, 300),
            $this->vente($session, TypeVente::Annulation, MoyenPaiement::Especes, -500),
            $this->vente($session, TypeVente::Annulation, MoyenPaiement::Carte, -800),
        ], []);

        // 10000 + 500 + 300 - 500
        $this->assertSame(10300, $service->theorique($session));
    }

    public function testAppointEtPrelevementPrisEnCompte(): void
    {
        $session = new SessionCaisse();
        $session->setCaisse(new Caisse());
        $session->setFondInitial(10000);

        $service = $this->creerService(
            [$this->vente($session, TypeVente::Vente, MoyenPaiement::Especes, 1200)],
            [
                new MouvementCaisse($session, 1, Chainage::CONDENSE_INITIAL, new \DateTimeImmutable(), TypeMouvement::Appoint, 2000, 'Monnaie'),
                new MouvementCaisse($session, 1, Chainage::CONDENSE_INITIAL, new \DateTimeImmutable(), TypeMouvement::Prelevement, 5000, 'Dépôt banque'),
            ],
        );

        // 10000 + 1200 + 2000 - 5000
        $this->assertSame(8200, $service->theorique($session));
    }

    public function testSessionSansOperation(): void
    {
        $session = new SessionCaisse();
        $session->setCaisse(new Caisse());
        $session->setFondInitial(15000);

        $this->assertSame(15000, $this->creerService([], [])->theorique($session));
    }
}
