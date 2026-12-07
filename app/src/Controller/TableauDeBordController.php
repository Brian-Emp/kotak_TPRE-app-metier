<?php

namespace App\Controller;

use App\Entity\Organisation;
use App\Entity\Utilisateur;
use App\Enum\EtatJournee;
use App\Enum\EtatSession;
use App\Repository\BoutiqueRepository;
use App\Repository\CaisseRepository;
use App\Repository\JourneeRepository;
use App\Repository\MouvementCaisseRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use App\Service\VerificationChaine;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// F-10 : état des caisses et chiffres de chaque boutique, mis à jour par public/js/tableau-de-bord.js
#[Route('/tableau-de-bord')]
#[IsGranted('ROLE_GERANTE')]
final class TableauDeBordController extends AbstractController
{
    public function __construct(
        private BoutiqueRepository $boutiqueRepository,
        private CaisseRepository $caisseRepository,
        private SessionCaisseRepository $sessionCaisseRepository,
        private VenteRepository $venteRepository,
        private MouvementCaisseRepository $mouvementCaisseRepository,
        private JourneeRepository $journeeRepository,
    ) {
    }

    #[Route(name: 'app_tableau_de_bord', methods: ['GET'])]
    public function index(#[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->render('tableau_de_bord/index.html.twig', [
            'donnees' => $this->construireDonnees($utilisateur->getOrganisation()),
        ]);
    }

    #[Route('/donnees', name: 'app_tableau_de_bord_donnees', methods: ['GET'])]
    public function donnees(#[CurrentUser] Utilisateur $utilisateur): JsonResponse
    {
        return $this->json($this->construireDonnees($utilisateur->getOrganisation()));
    }

    // T-14 : contrôle du journal de l'organisation de la gérante, à la demande
    #[Route('/integrite', name: 'app_tableau_de_bord_integrite', methods: ['GET'])]
    public function integrite(#[CurrentUser] Utilisateur $utilisateur, VerificationChaine $verificationChaine): Response
    {
        $resultat = $verificationChaine->verifier($utilisateur->getOrganisation());

        return $this->render('tableau_de_bord/integrite.html.twig', [
            'resultat' => $resultat,
            'controleLe' => new \DateTimeImmutable(),
        ]);
    }

    // sept requêtes en tout, quel que soit le nombre de ventes : les totaux sont calculés par SUM ... GROUP BY
    private function construireDonnees(Organisation $organisation): array
    {
        $aujourdhui = new \DateTimeImmutable('today');
        $hier = $aujourdhui->modify('-1 day');

        // sessions non clôturées, une par caisse ; si une caisse en a plusieurs, l'ouverte l'emporte
        $sessionsParCaisse = [];
        foreach ($this->sessionCaisseRepository->findNonClotureesParOrganisation($organisation) as $session) {
            $caisse = (string) $session->getCaisse()->getId();
            if (!isset($sessionsParCaisse[$caisse]) || $session->getEtat() === EtatSession::Ouverte) {
                $sessionsParCaisse[$caisse] = $session;
            }
        }

        $totauxParSession = [];
        $especesParSession = [];
        foreach ($this->venteRepository->totauxParSessionNonCloturee($organisation) as $ligne) {
            $totauxParSession[(string) $ligne['session']] = (int) $ligne['total'];
            $especesParSession[(string) $ligne['session']] = (int) $ligne['especes'];
        }

        $soldesParSession = [];
        foreach ($this->mouvementCaisseRepository->soldesParSessionNonCloturee($organisation) as $ligne) {
            $soldesParSession[(string) $ligne['session']] = (int) $ligne['solde'];
        }

        $chiffresDuJour = [];
        foreach ($this->venteRepository->totauxParBoutiqueEtDate($organisation, $aujourdhui) as $ligne) {
            $chiffresDuJour[(string) $ligne['boutique']] = (int) $ligne['total'];
        }

        $journeesDeLaVeille = [];
        foreach ($this->journeeRepository->findParOrganisationEtDate($organisation, $hier) as $journee) {
            $journeesDeLaVeille[(string) $journee->getBoutique()->getId()] = $journee;
        }

        // montants en centimes (entiers) à côté de leur texte affiché ; les totaux sont calculés ici, jamais dans la page
        $sessionsBloquees = 0;
        $caissesParBoutique = [];
        foreach ($this->caisseRepository->findPourOuverture($organisation, null, false) as $caisse) {
            $session = $sessionsParCaisse[(string) $caisse->getId()] ?? null;
            $theorique = null;
            $total = null;

            if ($session === null) {
                $etat = 'libre';
                $etatCode = 'libre';
                $tenue = '-';
            } else {
                $idSession = (string) $session->getId();
                $total = $totauxParSession[$idSession] ?? 0;
                $etatCode = $session->getEtat()->value;
                [$etat, $tenue] = match ($session->getEtat()) {
                    EtatSession::Ouverte => [
                        sprintf('ouverte par %s depuis %s', $session->getUtilisateur()->getNom(), $session->getOuverteLe()->format('H\\hi')),
                        sprintf('%s · depuis %s', $session->getUtilisateur()->getNom(), $session->getOuverteLe()->format('H\\hi')),
                    ],
                    EtatSession::Comptee => ['comptée', 'Comptage déclaré, clôture à faire'],
                    default => ['bloquée', 'Écart à justifier'],
                };
                if ($session->getEtat() === EtatSession::Bloquee) {
                    $sessionsBloquees++;
                }

                // même calcul que CalculTheorique : fond + espèces encaissées + appoints - prélèvements
                if ($session->getEtat() === EtatSession::Ouverte) {
                    $theorique = $session->getFondInitial() + ($especesParSession[$idSession] ?? 0) + ($soldesParSession[$idSession] ?? 0);
                }
            }

            $caissesParBoutique[(string) $caisse->getBoutique()->getId()][] = [
                'id' => (string) $caisse->getId(),
                'libelle' => $caisse->getLibelle(),
                'etat' => $etat,
                'etatCode' => $etatCode,
                'tenue' => $tenue,
                'theorique' => $theorique === null ? null : $this->euros($theorique),
                'theoriqueCentimes' => $theorique,
                'total' => $total === null ? null : $this->euros($total),
                'totalCentimes' => $total,
            ];
        }

        $totalDuJour = 0;
        $totalDeLaVeille = 0;
        $veilleIncomplete = false;
        $boutiques = [];
        foreach ($this->boutiqueRepository->findByOrganisation($organisation) as $boutique) {
            $id = (string) $boutique->getId();

            $veille = $journeesDeLaVeille[$id] ?? null;
            $veilleCentimes = null;
            if ($veille === null) {
                $chiffreDeLaVeille = 'aucune activité';
            } elseif ($veille->getEtat() === EtatJournee::Cloturee) {
                $veilleCentimes = $veille->getTotalTtc();
                $chiffreDeLaVeille = $this->euros($veilleCentimes);
                $totalDeLaVeille += $veilleCentimes;
            } else {
                $chiffreDeLaVeille = 'journée non clôturée';
                $veilleIncomplete = true;
            }

            $jourCentimes = $chiffresDuJour[$id] ?? 0;
            $totalDuJour += $jourCentimes;

            $boutiques[] = [
                'id' => $id,
                'nom' => $boutique->getNom(),
                'chiffreDuJour' => $this->euros($jourCentimes),
                'chiffreDuJourCentimes' => $jourCentimes,
                'chiffreDeLaVeille' => $chiffreDeLaVeille,
                'chiffreDeLaVeilleCentimes' => $veilleCentimes,
                'caisses' => $caissesParBoutique[$id] ?? [],
            ];
        }

        $maintenant = new \DateTimeImmutable();

        return [
            'miseAJour' => $maintenant->format('H:i:s'),
            'miseAJourTexte' => $maintenant->format('H\\hi'),
            'totaux' => [
                'jourCentimes' => $totalDuJour,
                'jour' => $this->euros($totalDuJour),
                'veilleCentimes' => $totalDeLaVeille,
                'veille' => $this->euros($totalDeLaVeille),
                'veilleIncomplete' => $veilleIncomplete,
                'sessionsBloquees' => $sessionsBloquees,
            ],
            'boutiques' => $boutiques,
        ];
    }

    // centimes vers texte affiché, par exemple 123456 donne « 1 234,56 € »
    private function euros(int $centimes): string
    {
        return number_format($centimes / 100, 2, ',', ' ') . ' €';
    }
}
