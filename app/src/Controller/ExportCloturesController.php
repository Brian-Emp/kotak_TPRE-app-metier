<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Exception\RegleMetierException;
use App\Service\ExportClotures;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// F-11 : export CSV des clôtures, pour un responsable (sa boutique) ou un comptable (toute l'organisation)
#[IsGranted('IS_AUTHENTICATED')]
final class ExportCloturesController extends AbstractController
{
    // priorité 1 : la route doit passer avant /clotures/{id}
    #[Route('/clotures/export', name: 'app_clotures_export', methods: ['GET'], priority: 1)]
    public function export(Request $request, ExportClotures $exportClotures, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        // le comptable n'hérite pas de ROLE_RESPONSABLE : un seul attribut #[IsGranted] ne suffit pas
        if (!$this->isGranted('ROLE_RESPONSABLE') && !$this->isGranted('ROLE_COMPTABLE')) {
            throw $this->createAccessDeniedException('Export réservé aux responsables et aux comptables.');
        }

        try {
            [$du, $au] = $exportClotures->periode($request->query->getString('du'), $request->query->getString('au'));
        } catch (RegleMetierException $erreur) {
            $this->addFlash('erreur', $erreur->getMessage());

            // retour au formulaire d'où vient la demande
            $journees = $request->query->getString('depuis') === 'journees' || !$this->isGranted('ROLE_COMPTABLE');

            return $this->redirectToRoute($journees ? 'app_journees' : 'app_clotures', [], Response::HTTP_SEE_OTHER);
        }

        $contenu = $exportClotures->exporter($utilisateur->getOrganisation(), $utilisateur->getBoutique(), $du, $au);

        $reponse = new Response($contenu);
        $reponse->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $reponse->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $exportClotures->nomFichier($du, $au),
        ));

        return $reponse;
    }
}
