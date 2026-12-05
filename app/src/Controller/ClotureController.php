<?php

namespace App\Controller;

use App\Entity\Journee;
use App\Entity\Utilisateur;
use App\Enum\EtatJournee;
use App\Repository\JourneeRepository;
use App\Repository\VentilationJourneeRepository;
use App\Security\Voter\OrganisationVoter;
use App\Service\Pagination;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// consultation des clôtures par le comptable (et la gérante) : lecture seule
#[Route('/clotures')]
#[IsGranted('ROLE_COMPTABLE')]
final class ClotureController extends AbstractController
{
    #[Route(name: 'app_clotures', methods: ['GET'])]
    public function index(Request $request, Pagination $pagination, JourneeRepository $journeeRepository, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $organisation = $utilisateur->getOrganisation();
        $page = $pagination->lirePage($request);
        $nombrePages = $pagination->nombrePages($page, $journeeRepository->compterCloturees($organisation, null));

        return $this->render('cloture/index.html.twig', [
            'journees' => $journeeRepository->findClotureesPage($organisation, null, $page, Pagination::PAR_PAGE),
            'page' => $page,
            'nombrePages' => $nombrePages,
        ]);
    }

    #[Route('/{id}', name: 'app_cloture_detail', methods: ['GET'])]
    public function detail(Journee $journee, VentilationJourneeRepository $ventilationJourneeRepository): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $journee);

        if ($journee->getEtat() !== EtatJournee::Cloturee) {
            throw $this->createNotFoundException('Cette journée n\'est pas clôturée.');
        }

        return $this->render('cloture/detail.html.twig', [
            'journee' => $journee,
            'ventilations' => $ventilationJourneeRepository->findParJournee($journee),
        ]);
    }
}
