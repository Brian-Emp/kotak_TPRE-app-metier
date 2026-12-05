<?php

namespace App\Service;

use App\Entity\MouvementCaisse;
use App\Entity\Vente;

// F-12 : chaque écriture du journal contient le condensé de la précédente de la même caisse
class Chainage
{
    public const CONDENSE_INITIAL = '0000000000000000000000000000000000000000000000000000000000000000';

    // l'id de la vente n'entre pas dans le calcul : il n'est connu qu'à l'enregistrement
    public function condenseVente(Vente $vente): string
    {
        $lignes = [];
        foreach ($vente->getLignes() as $ligne) {
            $lignes[] = [
                (string) $ligne->getProduit()->getId(),
                $ligne->getLibelle(),
                $ligne->getRayonLibelle(),
                $ligne->getQuantite(),
                $ligne->getPrixUnitaireTtc(),
                $ligne->getTauxValeur(),
                $ligne->getMontantTtc(),
                $ligne->getMontantTva(),
            ];
        }

        return $this->condenseDesChampsVente(
            $vente->getCondensePrecedent(),
            $vente->getNumero(),
            (string) $vente->getCaisse()->getId(),
            (string) $vente->getSession()->getId(),
            $vente->getHorodatage(),
            $vente->getType()->value,
            $vente->getMode()->value,
            $vente->getMoyenPaiement()->value,
            $vente->getTotalTtc(),
            $vente->getMotif(),
            $vente->getVenteAnnulee() === null ? null : (string) $vente->getVenteAnnulee()->getId(),
            $lignes,
        );
    }

    public function condenseMouvement(MouvementCaisse $mouvement): string
    {
        return $this->condenseDesChampsMouvement(
            $mouvement->getCondensePrecedent(),
            $mouvement->getNumero(),
            (string) $mouvement->getCaisse()->getId(),
            (string) $mouvement->getSession()->getId(),
            $mouvement->getHorodatage(),
            $mouvement->getType()->value,
            $mouvement->getMontant(),
            $mouvement->getMotif(),
        );
    }

    /**
     * Même calcul à partir des valeurs brutes : sert aussi au générateur d'historique, qui n'utilise pas les entités.
     *
     * @param array $lignes liste de [id produit, libellé, libellé du rayon, quantité, prix, taux, TTC, TVA]
     */
    public function condenseDesChampsVente(
        string $condensePrecedent,
        int $numero,
        string $caisseId,
        string $sessionId,
        \DateTimeImmutable $horodatage,
        string $type,
        string $mode,
        string $moyenPaiement,
        int $totalTtc,
        ?string $motif,
        ?string $venteAnnuleeId,
        array $lignes,
    ): string {
        // l'ordre de relecture des lignes en base n'est pas garanti : on les trie sur leur forme JSON
        usort($lignes, fn(array $a, array $b) => strcmp($this->json($a), $this->json($b)));

        return hash('sha256', $this->json([
            $condensePrecedent,
            $numero,
            $caisseId,
            $sessionId,
            $this->horodatage($horodatage),
            $type,
            $mode,
            $moyenPaiement,
            $totalTtc,
            $motif,
            $venteAnnuleeId,
            $lignes,
        ]));
    }

    public function condenseDesChampsMouvement(
        string $condensePrecedent,
        int $numero,
        string $caisseId,
        string $sessionId,
        \DateTimeImmutable $horodatage,
        string $type,
        int $montant,
        string $motif,
    ): string {
        return hash('sha256', $this->json([
            $condensePrecedent,
            $numero,
            $caisseId,
            $sessionId,
            $this->horodatage($horodatage),
            $type,
            $montant,
            $motif,
        ]));
    }

    // un tableau JSON garde la place de chaque champ : un « | » dans un motif ne peut pas se confondre avec un séparateur
    private function json(array $champs): string
    {
        return json_encode($champs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    // MySQL garde la seconde, sans les microsecondes : le condensé recalculé après relecture reste le même
    private function horodatage(\DateTimeImmutable $horodatage): string
    {
        return $horodatage->format('Y-m-d H:i:s');
    }
}
