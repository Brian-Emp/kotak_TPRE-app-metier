<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Entity\MouvementCaisse;
use App\Enum\TypeMouvement;
use App\Exception\RegleMetierException;
use App\Repository\SessionCaisseRepository;
use Doctrine\ORM\EntityManagerInterface;

class EnregistrementMouvement
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SessionCaisseRepository $sessionCaisseRepository,
    ) {
    }

    public function enregistrer(Caisse $caisse, TypeMouvement $type, int $montant, string $motif): MouvementCaisse
    {
        $session = $this->sessionCaisseRepository->findOuverteParCaisse($caisse);
        if ($session === null) {
            throw new RegleMetierException('Aucune session ouverte sur la caisse ' . $caisse->getLibelle() . '.', 409);
        }

        if ($montant <= 0) {
            throw new RegleMetierException('Le montant doit être supérieur à zéro.');
        }

        $motif = trim($motif);
        if ($motif === '') {
            throw new RegleMetierException('Le motif du mouvement est obligatoire.');
        }
        if (mb_strlen($motif) > 255) {
            throw new RegleMetierException('Le motif ne doit pas dépasser 255 caractères.');
        }

        $mouvement = new MouvementCaisse($session, new \DateTimeImmutable(), $type, $montant, $motif);
        $this->entityManager->persist($mouvement);
        $this->entityManager->flush();

        return $mouvement;
    }
}
