<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Entity\Organisation;
use App\Enum\ChaineJournal;
use App\Repository\AncrageClotureRepository;
use App\Repository\CaisseRepository;
use App\Repository\MouvementCaisseRepository;
use App\Repository\VenteRepository;

// T-14 : relit chaque chaîne du journal et signale toute écriture supprimée ou modifiée en dehors de l'application
class VerificationChaine
{
    public const MANQUANTE = 'écriture manquante';
    public const MAILLON_ROMPU = 'maillon rompu';
    public const CONTENU_MODIFIE = 'contenu modifié';
    public const FIN_DIFFERENTE = 'fin de chaîne différente de la clôture';

    // écritures lues par tranches de numéros : deux requêtes par tranche de ventes, une par tranche de mouvements
    private const TRANCHE = 1000;

    private int $controlees = 0;
    private array $anomalies = [];

    public function __construct(
        private CaisseRepository $caisseRepository,
        private VenteRepository $venteRepository,
        private MouvementCaisseRepository $mouvementCaisseRepository,
        private AncrageClotureRepository $ancrageClotureRepository,
        private Chainage $chainage,
    ) {
    }

    /**
     * @return array{controlees: int, anomalies: array}
     */
    public function verifier(Organisation $organisation): array
    {
        $this->controlees = 0;
        $this->anomalies = [];

        $caisses = [];
        foreach ($this->caisseRepository->findByOrganisation($organisation) as $caisse) {
            $caisses[] = [$caisse, $caisse->getBoutique()->getNom() . ' - ' . $caisse->getLibelle()];
        }

        foreach ($caisses as [$caisse, $libelle]) {
            $this->verifierChaine(
                $libelle,
                ChaineJournal::Ventes,
                $this->ventes($caisse),
                $this->ancrageClotureRepository->findParCaisseEtChaine($caisse, ChaineJournal::Ventes),
            );
            $this->verifierChaine(
                $libelle,
                ChaineJournal::Mouvements,
                $this->mouvements($caisse),
                $this->ancrageClotureRepository->findParCaisseEtChaine($caisse, ChaineJournal::Mouvements),
            );
        }

        return ['controlees' => $this->controlees, 'anomalies' => $this->anomalies];
    }

    // ventes de la caisse par numéro croissant, chacune avec son condensé recalculé sur les valeurs brutes
    // la lecture s'arrête au dernier numéro relevé au départ : une vente arrivée pendant le contrôle n'est pas lue à moitié
    private function ventes(Caisse $caisse): \Generator
    {
        $dernier = $this->venteRepository->dernierNumero($caisse);
        for ($du = 1; $du <= $dernier; $du += self::TRANCHE) {
            foreach ($this->venteRepository->findTrancheBrute($caisse, $du, min($du + self::TRANCHE - 1, $dernier)) as $vente) {
                $vente['recalcule'] = $this->chainage->condenseDesChampsVente(
                    $vente['condensePrecedent'],
                    $vente['numero'],
                    $vente['caisse'],
                    $vente['session'],
                    $vente['horodatage'],
                    $vente['type'],
                    $vente['mode'],
                    $vente['moyenPaiement'],
                    $vente['totalTtc'],
                    $vente['motif'],
                    $vente['venteAnnulee'],
                    $vente['lignes'],
                );
                yield $vente;
            }
        }
    }

    private function mouvements(Caisse $caisse): \Generator
    {
        $dernier = $this->mouvementCaisseRepository->dernierNumero($caisse);
        for ($du = 1; $du <= $dernier; $du += self::TRANCHE) {
            foreach ($this->mouvementCaisseRepository->findTrancheBrute($caisse, $du, min($du + self::TRANCHE - 1, $dernier)) as $mouvement) {
                $mouvement['recalcule'] = $this->chainage->condenseDesChampsMouvement(
                    $mouvement['condensePrecedent'],
                    $mouvement['numero'],
                    $mouvement['caisse'],
                    $mouvement['session'],
                    $mouvement['horodatage'],
                    $mouvement['type'],
                    $mouvement['montant'],
                    $mouvement['motif'],
                );
                yield $mouvement;
            }
        }
    }

    /**
     * @param iterable<array> $ecritures valeurs brutes par numéro croissant, avec le condensé recalculé
     * @param array $ancrages lignes [numero, condense, date]
     */
    private function verifierChaine(string $libelleCaisse, ChaineJournal $chaine, iterable $ecritures, array $ancrages): void
    {
        $ancragesParNumero = [];
        foreach ($ancrages as $ancrage) {
            $ancragesParNumero[$ancrage['numero']][] = $ancrage;
        }

        $numeroAttendu = 1;
        $condensePrecedent = Chainage::CONDENSE_INITIAL;

        foreach ($ecritures as $ecriture) {
            $this->controlees++;
            $numero = $ecriture['numero'];

            // après un trou, le lien avec l'écriture précédente est forcément rompu : on ne le signale pas deux fois
            if ($numero !== $numeroAttendu) {
                $detail = $numero - $numeroAttendu === 1
                    ? sprintf('le numéro %d est absent avant cette écriture', $numeroAttendu)
                    : sprintf('les numéros %d à %d sont absents avant cette écriture', $numeroAttendu, $numero - 1);
                $this->signaler(self::MANQUANTE, $libelleCaisse, $chaine, $numero, $ecriture, $detail);
            } elseif ($ecriture['condensePrecedent'] !== $condensePrecedent) {
                $this->signaler(self::MAILLON_ROMPU, $libelleCaisse, $chaine, $numero, $ecriture, 'le condensé précédent ne correspond pas à l\'écriture précédente');
            }

            if ($ecriture['recalcule'] !== $ecriture['condense']) {
                $this->signaler(self::CONTENU_MODIFIE, $libelleCaisse, $chaine, $numero, $ecriture, 'le condensé recalculé diffère du condensé enregistré');
            }

            foreach ($ancragesParNumero[$numero] ?? [] as $ancrage) {
                if ($ancrage['condense'] !== $ecriture['condense']) {
                    $this->signaler(self::FIN_DIFFERENTE, $libelleCaisse, $chaine, $numero, $ecriture, sprintf('le condensé diffère de celui relevé à la clôture du %s', $ancrage['date']->format('d/m/Y')));
                }
            }
            unset($ancragesParNumero[$numero]);

            $numeroAttendu = $numero + 1;
            $condensePrecedent = $ecriture['condense'];
        }

        // ancrages dont l'écriture n'a pas été rencontrée : elle a disparu depuis la clôture
        foreach ($ancragesParNumero as $numero => $liste) {
            foreach ($liste as $ancrage) {
                $this->signaler(self::FIN_DIFFERENTE, $libelleCaisse, $chaine, $numero, null, sprintf('l\'écriture relevée à la clôture du %s n\'existe plus', $ancrage['date']->format('d/m/Y')));
            }
        }
    }

    private function signaler(string $type, string $libelleCaisse, ChaineJournal $chaine, int $numero, ?array $ecriture, string $detail): void
    {
        $this->anomalies[] = [
            'type' => $type,
            'caisse' => $libelleCaisse,
            'chaine' => $chaine->value,
            'numero' => $numero,
            'id' => $ecriture['id'] ?? null,
            'horodatage' => isset($ecriture['horodatage']) ? $ecriture['horodatage']->format('d/m/Y H:i:s') : null,
            'detail' => $detail,
        ];
    }
}
