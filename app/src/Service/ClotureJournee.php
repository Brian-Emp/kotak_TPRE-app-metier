<?php

namespace App\Service;

use App\Entity\AncrageCloture;
use App\Entity\Journee;
use App\Entity\Utilisateur;
use App\Entity\VentilationJournee;
use App\Enum\ChaineJournal;
use App\Enum\EtatJournee;
use App\Enum\EtatSession;
use App\Enum\TypeVentilation;
use App\Exception\RegleMetierException;
use App\Repository\MouvementCaisseRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use Doctrine\ORM\EntityManagerInterface;

class ClotureJournee
{
    private const LIBELLES_ETATS = [
        'ouverte' => 'ouverte',
        'comptee' => 'comptée',
        'bloquee' => 'bloquée',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SessionCaisseRepository $sessionCaisseRepository,
        private VenteRepository $venteRepository,
        private MouvementCaisseRepository $mouvementCaisseRepository,
    ) {
    }

    public function cloturer(Journee $journee, Utilisateur $auteur): void
    {
        if ($journee->getEtat() === EtatJournee::Cloturee) {
            throw new RegleMetierException('Cette journée est déjà clôturée.', 409);
        }

        // RM-04 : toutes les sessions de la journée doivent être clôturées
        $enCause = [];
        $caisses = [];
        foreach ($this->sessionCaisseRepository->findParJournee($journee) as $session) {
            $caisses[spl_object_id($session->getCaisse())] = $session->getCaisse();
            if ($session->getEtat() !== EtatSession::Cloturee) {
                $enCause[] = sprintf(
                    '%s (%s) est %s',
                    $session->getCaisse()->getLibelle(),
                    $session->getUtilisateur()->getNom(),
                    self::LIBELLES_ETATS[$session->getEtat()->value],
                );
            }
        }
        if (count($enCause) > 0) {
            throw new RegleMetierException('Clôture impossible : ' . implode(', ', $enCause) . '.', 409);
        }

        // la somme des lignes doit retomber sur la somme des totaux des ventes
        $total = $this->venteRepository->totalParJournee($journee);
        $totalLignes = $this->venteRepository->totalLignesParJournee($journee);
        if ($total !== $totalLignes) {
            throw new RegleMetierException(sprintf(
                'Clôture impossible : le journal est incohérent (total des ventes %d centimes, total des lignes %d centimes).',
                $total,
                $totalLignes,
            ), 409);
        }

        foreach ($this->venteRepository->ventilationParTaux($journee) as $ligne) {
            $this->entityManager->persist(new VentilationJournee(
                $journee,
                TypeVentilation::Taux,
                $this->libelleTaux((int) $ligne['taux']),
                (int) $ligne['taux'],
                (int) $ligne['ttc'],
                (int) $ligne['tva'],
            ));
        }

        foreach ($this->venteRepository->ventilationParRayon($journee) as $ligne) {
            $this->entityManager->persist(new VentilationJournee(
                $journee,
                TypeVentilation::Rayon,
                $ligne['rayon'],
                null,
                (int) $ligne['ttc'],
                (int) $ligne['tva'],
            ));
        }

        // F-12 : fin de chaque chaîne des caisses de la journée, relevée au moment de la clôture
        foreach ($caisses as $caisse) {
            $derniereVente = $this->venteRepository->findDerniereDeLaCaisse($caisse);
            if ($derniereVente !== null) {
                $this->entityManager->persist(new AncrageCloture($journee, $caisse, ChaineJournal::Ventes, $derniereVente->getNumero(), $derniereVente->getCondense()));
            }

            $dernierMouvement = $this->mouvementCaisseRepository->findDerniereDeLaCaisse($caisse);
            if ($dernierMouvement !== null) {
                $this->entityManager->persist(new AncrageCloture($journee, $caisse, ChaineJournal::Mouvements, $dernierMouvement->getNumero(), $dernierMouvement->getCondense()));
            }
        }

        $journee->cloturer($auteur, $total, new \DateTimeImmutable());

        // ventilations, ancrages et clôture enregistrés ensemble : un seul flush
        $this->entityManager->flush();
    }

    // 55 pour mille donne « 5,5 % », 200 donne « 20 % »
    private function libelleTaux(int $tauxPourMille): string
    {
        $libelle = (string) intdiv($tauxPourMille, 10);
        if ($tauxPourMille % 10 !== 0) {
            $libelle .= ',' . ($tauxPourMille % 10);
        }

        return $libelle . ' %';
    }
}
