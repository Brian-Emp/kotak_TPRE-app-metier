<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Entity\LigneVente;
use App\Entity\Vente;
use App\Enum\TypeVente;
use App\Exception\RegleMetierException;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

class AnnulationVente
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SessionCaisseRepository $sessionCaisseRepository,
        private VenteRepository $venteRepository,
    ) {
    }

    // l'annulation est une nouvelle vente en négatif, la vente d'origine n'est jamais modifiée
    public function annuler(Caisse $caisse, Vente $vente, string $motif): Vente
    {
        $session = $this->sessionCaisseRepository->findOuverteParCaisse($caisse);
        if ($session === null) {
            throw new RegleMetierException('Aucune session ouverte sur la caisse ' . $caisse->getLibelle() . '.', 409);
        }

        if ($vente->getSession()->getCaisse()->getBoutique() !== $caisse->getBoutique()) {
            throw new RegleMetierException('Vente introuvable dans cette boutique.', 404);
        }

        if ($vente->getType() === TypeVente::Annulation) {
            throw new RegleMetierException('Une annulation ne peut pas être annulée.', 409);
        }

        if ($this->venteRepository->findAnnulationDe($vente) !== null) {
            throw new RegleMetierException('Cette vente est déjà annulée.', 409);
        }

        $motif = trim($motif);
        if ($motif === '') {
            throw new RegleMetierException('Le motif de l\'annulation est obligatoire.');
        }
        if (mb_strlen($motif) > 255) {
            throw new RegleMetierException('Le motif ne doit pas dépasser 255 caractères.');
        }

        $annulation = new Vente(
            $session,
            new \DateTimeImmutable(),
            TypeVente::Annulation,
            $vente->getMode(),
            $vente->getMoyenPaiement(),
            -$vente->getTotalTtc(),
            $motif,
            $vente,
        );

        foreach ($vente->getLignes() as $ligne) {
            new LigneVente(
                $annulation,
                $ligne->getProduit(),
                $ligne->getLibelle(),
                $ligne->getRayon(),
                $ligne->getRayonLibelle(),
                -$ligne->getQuantite(),
                $ligne->getPrixUnitaireTtc(),
                $ligne->getTauxValeur(),
                -$ligne->getMontantTtc(),
                -$ligne->getMontantTva(),
            );
        }

        $this->entityManager->persist($annulation);

        // deux annulations au même moment : l'index unique de la base refuse la seconde
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new RegleMetierException('Cette vente est déjà annulée.', 409, $e);
        }

        return $annulation;
    }
}
