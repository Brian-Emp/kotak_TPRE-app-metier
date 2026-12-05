<?php

namespace App\Service;

use App\Entity\MouvementCaisse;
use App\Entity\Organisation;
use App\Entity\Vente;
use App\Enum\ChaineJournal;
use App\Repository\AncrageClotureRepository;
use App\Repository\CaisseRepository;
use App\Repository\MouvementCaisseRepository;
use App\Repository\VenteRepository;
use Doctrine\ORM\EntityManagerInterface;

// T-14 : relit chaque chaîne du journal et signale toute écriture supprimée ou modifiée en dehors de l'application
class VerificationChaine
{
    public const MANQUANTE = 'écriture manquante';
    public const MAILLON_ROMPU = 'maillon rompu';
    public const CONTENU_MODIFIE = 'contenu modifié';
    public const FIN_DIFFERENTE = 'fin de chaîne différente de la clôture';

    // la mémoire est vidée toutes les 100 écritures
    private const TAILLE_LOT = 100;

    private int $controlees = 0;
    private array $anomalies = [];

    public function __construct(
        private EntityManagerInterface $entityManager,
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

        // libellés lus avant le premier clear, tant que les boutiques peuvent encore être chargées
        $caisses = [];
        foreach ($this->caisseRepository->findByOrganisation($organisation) as $caisse) {
            $caisses[] = [$caisse, $caisse->getBoutique()->getNom() . ' - ' . $caisse->getLibelle()];
        }

        foreach ($caisses as [$caisse, $libelle]) {
            $this->verifierChaine(
                $libelle,
                ChaineJournal::Ventes,
                $this->venteRepository->parcourirLaChaine($caisse),
                $this->ancrageClotureRepository->findParCaisseEtChaine($caisse, ChaineJournal::Ventes),
            );
            $this->verifierChaine(
                $libelle,
                ChaineJournal::Mouvements,
                $this->mouvementCaisseRepository->parcourirLaChaine($caisse),
                $this->ancrageClotureRepository->findParCaisseEtChaine($caisse, ChaineJournal::Mouvements),
            );
        }

        return ['controlees' => $this->controlees, 'anomalies' => $this->anomalies];
    }

    /**
     * @param iterable<Vente|MouvementCaisse> $ecritures par numéro croissant
     * @param array $ancrages lignes [numero, condense, date]
     */
    private function verifierChaine(string $caisse, ChaineJournal $chaine, iterable $ecritures, array $ancrages): void
    {
        $ancragesParNumero = [];
        foreach ($ancrages as $ancrage) {
            $ancragesParNumero[$ancrage['numero']][] = $ancrage;
        }

        $numeroAttendu = 1;
        $condensePrecedent = Chainage::CONDENSE_INITIAL;

        foreach ($ecritures as $ecriture) {
            $this->controlees++;
            $numero = $ecriture->getNumero();

            // après un trou, le lien avec l'écriture précédente est forcément rompu : on ne le signale pas deux fois
            if ($numero !== $numeroAttendu) {
                $detail = $numero - $numeroAttendu === 1
                    ? sprintf('le numéro %d est absent avant cette écriture', $numeroAttendu)
                    : sprintf('les numéros %d à %d sont absents avant cette écriture', $numeroAttendu, $numero - 1);
                $this->signaler(self::MANQUANTE, $caisse, $chaine, $numero, $ecriture, $detail);
            } elseif ($ecriture->getCondensePrecedent() !== $condensePrecedent) {
                $this->signaler(self::MAILLON_ROMPU, $caisse, $chaine, $numero, $ecriture, 'le condensé précédent ne correspond pas à l\'écriture précédente');
            }

            $recalcule = $ecriture instanceof Vente ? $this->chainage->condenseVente($ecriture) : $this->chainage->condenseMouvement($ecriture);
            if ($recalcule !== $ecriture->getCondense()) {
                $this->signaler(self::CONTENU_MODIFIE, $caisse, $chaine, $numero, $ecriture, 'le condensé recalculé diffère du condensé enregistré');
            }

            foreach ($ancragesParNumero[$numero] ?? [] as $ancrage) {
                if ($ancrage['condense'] !== $ecriture->getCondense()) {
                    $this->signaler(self::FIN_DIFFERENTE, $caisse, $chaine, $numero, $ecriture, sprintf('le condensé diffère de celui relevé à la clôture du %s', $ancrage['date']->format('d/m/Y')));
                }
            }
            unset($ancragesParNumero[$numero]);

            $numeroAttendu = $numero + 1;
            $condensePrecedent = $ecriture->getCondense();

            if ($this->controlees % self::TAILLE_LOT === 0) {
                $this->entityManager->clear();
            }
        }

        // ancrages dont l'écriture n'a pas été rencontrée : elle a disparu depuis la clôture
        foreach ($ancragesParNumero as $numero => $liste) {
            foreach ($liste as $ancrage) {
                $this->signaler(self::FIN_DIFFERENTE, $caisse, $chaine, $numero, null, sprintf('l\'écriture relevée à la clôture du %s n\'existe plus', $ancrage['date']->format('d/m/Y')));
            }
        }
    }

    private function signaler(string $type, string $caisse, ChaineJournal $chaine, int $numero, Vente|MouvementCaisse|null $ecriture, string $detail): void
    {
        $this->anomalies[] = [
            'type' => $type,
            'caisse' => $caisse,
            'chaine' => $chaine->value,
            'numero' => $numero,
            'id' => $ecriture === null ? null : (string) $ecriture->getId(),
            'horodatage' => $ecriture?->getHorodatage()->format('d/m/Y H:i:s'),
            'detail' => $detail,
        ];
    }
}
