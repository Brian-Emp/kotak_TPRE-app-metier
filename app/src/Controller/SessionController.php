<?php

namespace App\Controller;

use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use App\Form\ComptageType;
use App\Form\OuvertureSessionType;
use App\Repository\CaisseRepository;
use App\Repository\ComptageRepository;
use App\Repository\MouvementCaisseRepository;
use App\Repository\SessionCaisseRepository;
use App\Repository\VenteRepository;
use App\Security\Voter\OrganisationVoter;
use App\Service\CalculTheorique;
use App\Service\ClotureSession;
use App\Service\DeclarationComptage;
use App\Service\OuvertureSession;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ma-caisse')]
#[IsGranted('ROLE_CAISSIER')]
final class SessionController extends AbstractController
{
    public function __construct(
        private SessionCaisseRepository $sessionCaisseRepository,
        private VenteRepository $venteRepository,
        private MouvementCaisseRepository $mouvementCaisseRepository,
        private ComptageRepository $comptageRepository,
        private CalculTheorique $calculTheorique,
    ) {
    }

    #[Route(name: 'app_ma_caisse', methods: ['GET', 'POST'])]
    public function maCaisse(
        Request $request,
        CaisseRepository $caisseRepository,
        OuvertureSession $ouvertureSession,
        #[CurrentUser] Utilisateur $utilisateur,
    ): Response {
        // session ouverte, comptée ou bloquée : on l'affiche quel que soit son état
        $session = $this->sessionCaisseRepository->findNonClotureeParUtilisateur($utilisateur);
        if ($session !== null && !$request->isMethod('POST')) {
            return $this->afficherSession($session);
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

    #[Route('/comptage', name: 'app_ma_caisse_comptage', methods: ['POST'])]
    public function comptage(Request $request, DeclarationComptage $declarationComptage, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $session = $this->sessionCaisseRepository->findNonClotureeParUtilisateur($utilisateur);
        if ($session === null) {
            return $this->redirectToRoute('app_ma_caisse', [], Response::HTTP_SEE_OTHER);
        }
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $session);

        $form = $this->creerFormulaireComptage();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $declarationComptage->declarer($session, $utilisateur, $form->get('compte')->getData());

                return $this->redirectToRoute('app_ma_caisse', [], Response::HTTP_SEE_OTHER);
            } catch (RegleMetierException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->afficherSession($session, $form);
    }

    #[Route('/cloture', name: 'app_ma_caisse_cloture', methods: ['POST'])]
    public function cloture(Request $request, ClotureSession $clotureSession, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $session = $this->sessionCaisseRepository->findNonClotureeParUtilisateur($utilisateur);
        if ($session === null) {
            return $this->redirectToRoute('app_ma_caisse', [], Response::HTTP_SEE_OTHER);
        }
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $session);

        if (!$this->isCsrfTokenValid('cloture' . $session->getId(), $request->request->getString('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide : rechargez la page.');

            return $this->redirectToRoute('app_ma_caisse', [], Response::HTTP_SEE_OTHER);
        }

        try {
            $clotureSession->cloturer($session, $utilisateur);
            $this->addFlash('succes', 'Session clôturée.');
        } catch (RegleMetierException $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('app_ma_caisse', [], Response::HTTP_SEE_OTHER);
    }

    private function creerFormulaireComptage(): FormInterface
    {
        return $this->createForm(ComptageType::class, null, [
            'action' => $this->generateUrl('app_ma_caisse_comptage'),
        ]);
    }

    private function afficherSession(SessionCaisse $session, ?FormInterface $formComptage = null): Response
    {
        $donnees = [
            'session' => $session,
            'ventes' => $this->venteRepository->findParSession($session),
            'mouvements' => $this->mouvementCaisseRepository->findParSession($session),
        ];

        if ($session->getEtat() === EtatSession::Ouverte) {
            $donnees['theorique'] = $this->calculTheorique->theorique($session);
            $donnees['formComptage'] = $formComptage ?? $this->creerFormulaireComptage();
        } else {
            $donnees['comptage'] = $this->comptageRepository->findParSession($session);
        }

        return $this->render('session/ma_caisse.html.twig', $donnees);
    }
}
