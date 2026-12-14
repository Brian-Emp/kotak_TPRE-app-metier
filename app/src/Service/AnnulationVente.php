<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Entity\LigneVente;
use App\Entity\SessionCaisse;
use App\Entity\Vente;
use App\Enum\TypeVente;
use App\Exception\RegleMetierException;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class AnnulationVente
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SessionCaisseRepository $sessionCaisseRepository,
        private VenteRepository $venteRepository,
        private Chainage $chainage,
    ) {
    }

    // l'annulation est une nouvelle vente en négatif, la vente d'origine n'est jamais modifiée
    public function annuler(Caisse $caisse, Vente $vente, string $motif): Vente
    {
        // même réponse qu'une vente inexistante : rien n'indique qu'elle existe ailleurs
        if ($vente->getSession()->getCaisse()->getBoutique() !== $caisse->getBoutique()) {
            throw new RegleMetierException('Vente introuvable.', 404);
        }

        $session = $this->sessionCaisseRepository->findOuverteParCaisse($caisse);
        if ($session === null) {
            throw new RegleMetierException('Aucune session ouverte sur la caisse ' . $caisse->getLibelle() . '.', 409);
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

        // deux annulations au même moment : l'index unique de la base refuse la seconde
        try {
            return $this->entityManager->wrapInTransaction(fn(): Vente => $this->creerAnnulation($session, $vente, $motif));
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), 'vente_annulee_unique')) {
                throw $e;
            }

            throw new RegleMetierException('Cette vente est déjà annulée.', 409, $e);
        }
    }

    // appelée dans la transaction : le verrou sur la caisse donne à l'annulation le rang suivant de la chaîne
    private function creerAnnulation(SessionCaisse $session, Vente $vente, string $motif): Vente
    {
        $this->entityManager->lock($session->getCaisse(), LockMode::PESSIMISTIC_WRITE);
        $derniere = $this->venteRepository->findDerniereDeLaCaisse($session->getCaisse());

        $annulation = new Vente(
            $session,
            ($derniere?->getNumero() ?? 0) + 1,
            $derniere?->getCondense() ?? Chainage::CONDENSE_INITIAL,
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

        $annulation->sceller($this->chainage->condenseVente($annulation));

        $this->entityManager->persist($annulation);
        $this->entityManager->flush();

        return $annulation;
    }
}
