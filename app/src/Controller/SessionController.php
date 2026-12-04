<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Exception\RegleMetierException;
use App\Form\OuvertureSessionType;
use App\Repository\CaisseRepository;
use App\Repository\MouvementCaisseRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use App\Security\Voter\OrganisationVoter;
use App\Service\CalculTheorique;
use App\Service\OuvertureSession;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ma-caisse')]
#[IsGranted('ROLE_CAISSIER')]
final class SessionController extends AbstractController
{
    #[Route(name: 'app_ma_caisse', methods: ['GET', 'POST'])]
    public function maCaisse(
        Request $request,
        SessionCaisseRepository $sessionCaisseRepository,
        CaisseRepository $caisseRepository,
        OuvertureSession $ouvertureSession,
        VenteRepository $venteRepository,
        MouvementCaisseRepository $mouvementCaisseRepository,
        CalculTheorique $calculTheorique,
        #[CurrentUser] Utilisateur $utilisateur,
    ): Response {
        $sessionOuverte = $sessionCaisseRepository->findOuverteParUtilisateur($utilisateur);
        if ($sessionOuverte !== null && !$request->isMethod('POST')) {
            return $this->render('session/ma_caisse.html.twig', [
                'session' => $sessionOuverte,
                'ventes' => $venteRepository->findParSession($sessionOuverte),
                'mouvements' => $mouvementCaisseRepository->findParSession($sessionOuverte),
                'theorique' => $calculTheorique->theorique($sessionOuverte),
            ]);
        }

        // on n'affiche que les caisses libres ; à l'envoi, c'est le service qui refuse une caisse déjà ouverte
        $libresSeulement = !$request->isMethod('POST');

        // la gérante voit toutes les caisses de l'organisation, les autres celles de leur boutique
        if ($this->isGranted('ROLE_GERANTE')) {
            $caisses = $caisseRepository->findPourOuverture($utilisateur->getOrganisation(), null, $libresSeulement);
        } elseif ($utilisateur->getBoutique() !== null) {
            $caisses = $caisseRepository->findPourOuverture($utilisateur->getOrganisation(), $utilisateur->getBoutique(), $libresSeulement);
        } else {
            $caisses = [];
        }

        $form = $this->createForm(OuvertureSessionType::class, null, ['caisses' => $caisses]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $caisse = $form->get('caisse')->getData();
            $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $caisse);

            try {
                $ouvertureSession->ouvrir($caisse, $utilisateur, $form->get('fondInitial')->getData());

                return $this->redirectToRoute('app_ma_caisse', [], Response::HTTP_SEE_OTHER);
            } catch (RegleMetierException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('session/ma_caisse.html.twig', [
            'session' => null,
            'form' => $form,
        ]);
    }
}
