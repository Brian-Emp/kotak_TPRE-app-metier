<?php

namespace App\Controller;

use App\Entity\Journee;
use App\Entity\Utilisateur;
use App\Enum\EtatJournee;
use App\Exception\RegleMetierException;
use App\Repository\JourneeRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use App\Repository\VentilationJourneeRepository;
use App\Security\Voter\OrganisationVoter;
use App\Service\ClotureJournee;
use App\Service\Pagination;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/journees')]
#[IsGranted('ROLE_RESPONSABLE')]
final class JourneeController extends AbstractController
{
    #[Route(name: 'app_journees', methods: ['GET'])]
    public function index(
        Request $request,
        Pagination $pagination,
        JourneeRepository $journeeRepository,
        SessionCaisseRepository $sessionCaisseRepository,
        VenteRepository $venteRepository,
        #[CurrentUser] Utilisateur $utilisateur,
    ): Response {
        $enCours = [];
        $cloturees = [];
        $page = $pagination->lirePage($request);
        $nombrePages = 1;

        // la gérante voit toute l'organisation, un responsable sa boutique
        if ($this->isGranted('ROLE_GERANTE') || $utilisateur->getBoutique() !== null) {
            $boutique = $this->isGranted('ROLE_GERANTE') ? null : $utilisateur->getBoutique();

            foreach ($journeeRepository->findNonClotureesPour($utilisateur->getOrganisation(), $boutique) as $journee) {
                $enCours[] = [
                    'journee' => $journee,
                    'sessions' => $sessionCaisseRepository->findParJournee($journee),
                    'total' => $venteRepository->totalParJournee($journee),
                ];
            }
            $nombrePages = $pagination->nombrePages($page, $journeeRepository->compterCloturees($utilisateur->getOrganisation(), $boutique));
            $cloturees = $journeeRepository->findClotureesPage($utilisateur->getOrganisation(), $boutique, $page, Pagination::PAR_PAGE);
        }

        return $this->render('journee/index.html.twig', [
            'enCours' => $enCours,
            'cloturees' => $cloturees,
            'page' => $page,
            'nombrePages' => $nombrePages,
        ]);
    }

    #[Route('/{id}', name: 'app_journee_detail', methods: ['GET'])]
    public function detail(
        Journee $journee,
        SessionCaisseRepository $sessionCaisseRepository,
        VenteRepository $venteRepository,
        VentilationJourneeRepository $ventilationJourneeRepository,
    ): Response {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $journee);

        // journée clôturée : on lit la ventilation figée, sans rien recalculer
        if ($journee->getEtat() === EtatJournee::Cloturee) {
            return $this->render('journee/detail.html.twig', [
                'journee' => $journee,
                'ventilations' => $ventilationJourneeRepository->findParJournee($journee),
            ]);
        }

        return $this->render('journee/detail.html.twig', [
            'journee' => $journee,
            'sessions' => $sessionCaisseRepository->findParJournee($journee),
            'total' => $venteRepository->totalParJournee($journee),
        ]);
    }

    #[Route('/{id}/cloturer', name: 'app_journee_cloturer', methods: ['POST'])]
    public function cloturer(Journee $journee, Request $request, ClotureJournee $clotureJournee, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $journee);

        if (!$this->isCsrfTokenValid('cloturer' . $journee->getId(), $request->request->getString('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide : rechargez la page.');

            return $this->redirectToRoute('app_journees', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $clotureJournee->cloturer($journee, $utilisateur);
            $this->addFlash('succes', 'Journée du ' . $journee->getDate()->format('d/m/Y') . ' clôturée pour ' . $journee->getBoutique()->getNom() . '.');
        } catch (RegleMetierException $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('app_journees', [], Response::HTTP_SEE_OTHER);
    }
}
