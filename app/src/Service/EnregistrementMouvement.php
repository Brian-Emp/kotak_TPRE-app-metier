<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Entity\MouvementCaisse;
use App\Enum\TypeMouvement;
use App\Exception\RegleMetierException;
use App\Repository\MouvementCaisseRepository;
use App\Repository\SessionCaisseRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class EnregistrementMouvement
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SessionCaisseRepository $sessionCaisseRepository,
        private MouvementCaisseRepository $mouvementCaisseRepository,
        private Chainage $chainage,
    ) {
    }

    public function enregistrer(Caisse $caisse, TypeMouvement $type, int $montant, string $motif): MouvementCaisse
    {
        $session = $this->sessionCaisseRepository->findOuverteParCaisse($caisse);
        if ($session === null) {
            throw new RegleMetierException('Aucune session ouverte sur la caisse ' . $caisse->getLibelle() . '.', 409);
        }

        if ($montant <= 0 || $montant > 1000000) {
            throw new RegleMetierException('Le montant doit être compris entre 0,01 € et 10 000 €.');
        }

        $motif = trim($motif);
        if ($motif === '') {
            throw new RegleMetierException('Le motif du mouvement est obligatoire.');
        }
        if (mb_strlen($motif) > 255) {
            throw new RegleMetierException('Le motif ne doit pas dépasser 255 caractères.');
        }

        // même principe que pour les ventes, sur la chaîne des mouvements de la caisse
        return $this->entityManager->wrapInTransaction(function () use ($session, $type, $montant, $motif): MouvementCaisse {
            $this->entityManager->lock($session->getCaisse(), LockMode::PESSIMISTIC_WRITE);
            $dernier = $this->mouvementCaisseRepository->findDerniereDeLaCaisse($session->getCaisse());

            $mouvement = new MouvementCaisse(
                $session,
                ($dernier?->getNumero() ?? 0) + 1,
                $dernier?->getCondense() ?? Chainage::CONDENSE_INITIAL,
                new \DateTimeImmutable(),
                $type,
                $montant,
                $motif,
            );
            $mouvement->sceller($this->chainage->condenseMouvement($mouvement));

            $this->entityManager->persist($mouvement);
            $this->entityManager->flush();

            return $mouvement;
        });
    }
}
