<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Repository\OrganisationRepository;
use App\Entity\Organisation;
use Symfony\Component\HttpFoundation\Request;
use Doctrine\ORM\EntityManagerInterface;
use App\Enum\EtatOrganisation;

#[IsGranted('ROLE_EDITEUR')]
#[Route('/editeur')]
final class EditeurController extends AbstractController
{
    #[Route('', name: 'app_editeur')]
    public function index(OrganisationRepository $repository): Response
    {
        return $this->render('editeur/index.html.twig', [
            'organisations' => $repository->findAll()
        ]);
    }

    #[Route('/organisations/{id}/etat', name: 'app_editeur_etat', methods: ['POST'])]
    public function changerEtat(Organisation $organisation, Request $request, EntityManagerInterface $em): Response
    {
        // Vérification du token CSRF
        if (!$this->isCsrfTokenValid('etat' . $organisation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($organisation->getEtat() === EtatOrganisation::Active) {
            $organisation->setEtat(EtatOrganisation::Suspendue);
        } else {
            $organisation->setEtat(EtatOrganisation::Active);
        }
        // pas de psersist, doctrine suis deja l'objet
        $em->flush();

        return $this->redirectToRoute('app_editeur');
    }
}
