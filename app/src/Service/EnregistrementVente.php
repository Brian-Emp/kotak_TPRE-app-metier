<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Entity\LigneVente;
use App\Entity\Vente;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeVente;
use App\Exception\RegleMetierException;
use App\Repository\ProduitRepository;
use App\Repository\RegleTauxRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

class EnregistrementVente
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SessionCaisseRepository $sessionCaisseRepository,
        private ProduitRepository $produitRepository,
        private RegleTauxRepository $regleTauxRepository,
        private CalculTva $calculTva,
        private VenteRepository $venteRepository,
        private Chainage $chainage,
    ) {
    }

    /**
     * @param array $lignes liste de [identifiant du produit, quantité]
     */
    public function enregistrer(Caisse $caisse, ModeConsommation $mode, MoyenPaiement $paiement, array $lignes): Vente
    {
        $session = $this->sessionCaisseRepository->findOuverteParCaisse($caisse);
        if ($session === null) {
            throw new RegleMetierException('Aucune session ouverte sur la caisse ' . $caisse->getLibelle() . '.', 409);
        }

        if (count($lignes) === 0) {
            throw new RegleMetierException('La vente doit contenir au moins une ligne.');
        }

        // on vérifie et on calcule toutes les lignes avant de créer quoi que ce soit
        $details = [];
        $total = 0;
        foreach ($lignes as [$produitId, $quantite]) {
            if (!is_int($quantite) || $quantite <= 0 || $quantite > 1000) {
                throw new RegleMetierException('La quantité doit être un nombre entier entre 1 et 1000.');
            }

            $produit = null;
            if (is_string($produitId) && Uuid::isValid($produitId)) {
                $produit = $this->produitRepository->find(Uuid::fromString($produitId));
            }
            if ($produit === null || $produit->getRayon()->getBoutique() !== $caisse->getBoutique()) {
                throw new RegleMetierException('Produit introuvable dans cette boutique.');
            }
            if (!$produit->isActif()) {
                throw new RegleMetierException('Le produit ' . $produit->getLibelle() . ' n\'est plus en vente.');
            }

            $regle = $this->regleTauxRepository->findPourCategorieEtMode($produit->getCategorieFiscale(), $mode);
            if ($regle === null) {
                throw new RegleMetierException('Aucun taux de TVA défini pour le produit ' . $produit->getLibelle() . '.');
            }

            $taux = $regle->getTaux()->getValeur();
            $montantTtc = $produit->getPrixTtc() * $quantite;
            $details[] = [$produit, $quantite, $taux, $montantTtc, $this->calculTva->montantTva($montantTtc, $taux)];
            $total += $montantTtc;
        }

        // plafond bien en dessous de la limite des colonnes INT : une erreur de saisie de la caisse est refusée
        if ($total > 10000000) {
            throw new RegleMetierException('Le total de la vente ne peut pas dépasser 100 000 €.');
        }

        // le verrou sur la caisse fait attendre une seconde vente simultanée : chaque vente prend un rang différent
        return $this->entityManager->wrapInTransaction(function () use ($session, $mode, $paiement, $total, $details): Vente {
            $this->entityManager->lock($session->getCaisse(), LockMode::PESSIMISTIC_WRITE);
            $derniere = $this->venteRepository->findDerniereDeLaCaisse($session->getCaisse());

            $vente = new Vente(
                $session,
                ($derniere?->getNumero() ?? 0) + 1,
                $derniere?->getCondense() ?? Chainage::CONDENSE_INITIAL,
                new \DateTimeImmutable(),
                TypeVente::Vente,
                $mode,
                $paiement,
                $total,
            );

            // chaque ligne recopie le libellé, le prix, le rayon et le taux du moment, et se rattache à la vente
            foreach ($details as [$produit, $quantite, $taux, $montantTtc, $montantTva]) {
                new LigneVente(
                    $vente,
                    $produit,
                    $produit->getLibelle(),
                    $produit->getRayon(),
                    $produit->getRayon()->getLibelle(),
                    $quantite,
                    $produit->getPrixTtc(),
                    $taux,
                    $montantTtc,
                    $montantTva,
                );
            }

            $vente->sceller($this->chainage->condenseVente($vente));

            // les lignes suivent la vente (cascade) : tout ou rien
            $this->entityManager->persist($vente);
            $this->entityManager->flush();

            return $vente;
        });
    }
}
