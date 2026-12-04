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
            if (!is_int($quantite) || $quantite <= 0) {
                throw new RegleMetierException('La quantité doit être un nombre entier supérieur à zéro.');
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

        $vente = new Vente($session, new \DateTimeImmutable(), TypeVente::Vente, $mode, $paiement, $total);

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

        // les lignes suivent la vente (cascade) : un seul flush, donc une seule transaction, tout ou rien
        $this->entityManager->persist($vente);
        $this->entityManager->flush();

        return $vente;
    }
}
