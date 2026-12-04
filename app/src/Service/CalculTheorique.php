<?php

namespace App\Service;

use App\Entity\SessionCaisse;
use App\Enum\MoyenPaiement;
use App\Enum\TypeMouvement;
use App\Repository\MouvementCaisseRepository;
use App\Repository\VenteRepository;

class CalculTheorique
{
    public function __construct(
        private VenteRepository $venteRepository,
        private MouvementCaisseRepository $mouvementCaisseRepository,
    ) {
    }

    // espèces attendues dans le tiroir : fond + ventes et annulations en espèces + appoints - prélèvements
    public function theorique(SessionCaisse $session): int
    {
        $theorique = $session->getFondInitial();

        foreach ($this->venteRepository->findParSession($session) as $vente) {
            if ($vente->getMoyenPaiement() === MoyenPaiement::Especes) {
                $theorique += $vente->getTotalTtc();
            }
        }

        foreach ($this->mouvementCaisseRepository->findParSession($session) as $mouvement) {
            if ($mouvement->getType() === TypeMouvement::Appoint) {
                $theorique += $mouvement->getMontant();
            } else {
                $theorique -= $mouvement->getMontant();
            }
        }

        return $theorique;
    }
}
