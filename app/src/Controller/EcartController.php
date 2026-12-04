<?php

namespace App\Controller;

use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Exception\RegleMetierException;
use App\Repository\ComptageRepository;
use App\Security\Voter\OrganisationVoter;
use App\Service\JustificationEcart;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ecarts')]
#[IsGranted('ROLE_RESPONSABLE')]
final class EcartController extends AbstractController
{
    #[Route(name: 'app_ecarts', methods: ['GET'])]
    public function index(ComptageRepository $comptageRepository, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        // la gérante voit toute l'organisation, un responsable sa boutique
        if ($this->isGranted('ROLE_GERANTE')) {
            $comptages = $comptageRepository->findBloquesPour($utilisateur->getOrganisation(), null);
        } elseif ($utilisateur->getBoutique() !== null) {
            $comptages = $comptageRepository->findBloquesPour($utilisateur->getOrganisation(), $utilisateur->getBoutique());
        } else {
            $comptages = [];
        }

        return $this->render('ecart/index.html.twig', [
            'comptages' => $comptages,
        ]);
    }

    #[Route('/{id}/justifier', name: 'app_ecart_justifier', methods: ['POST'])]
    public function justifier(SessionCaisse $session, Request $request, JustificationEcart $justificationEcart, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $session);

        if (!$this->isCsrfTokenValid('justifier' . $session->getId(), $request->request->getString('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide : rechargez la page.');

            return $this->redirectToRoute('app_ecarts', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $justificationEcart->justifier($session, $utilisateur, $request->request->getString('motif'));
            $this->addFlash('succes', 'Écart justifié, la session de ' . $session->getCaisse()->getLibelle() . ' est clôturée.');
        } catch (RegleMetierException $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('app_ecarts', [], Response::HTTP_SEE_OTHER);
    }
}
