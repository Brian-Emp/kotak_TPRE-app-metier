<?php

namespace App\Controller;

use App\Entity\Boutique;
use App\Entity\Utilisateur;
use App\Form\BoutiqueType;
use App\Repository\BoutiqueRepository;
use App\Security\Voter\OrganisationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/boutiques')]
#[IsGranted('ROLE_GERANTE')]
final class BoutiqueController extends AbstractController
{
    #[Route(name: 'app_boutique_index', methods: ['GET'])]
    public function index(BoutiqueRepository $boutiqueRepository, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->render('boutique/index.html.twig', [
            'boutiques' => $boutiqueRepository->findByOrganisation($utilisateur->getOrganisation()),
        ]);
    }

    #[Route('/nouveau', name: 'app_boutique_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $boutique = new Boutique();
        $form = $this->createForm(BoutiqueType::class, $boutique);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // l'organisation est celle de la gérante connectée, jamais une valeur du formulaire
            $boutique->setOrganisation($utilisateur->getOrganisation());
            $entityManager->persist($boutique);
            $entityManager->flush();

            return $this->redirectToRoute('app_boutique_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('boutique/new.html.twig', [
            'boutique' => $boutique,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_boutique_show', methods: ['GET'])]
    public function show(Boutique $boutique): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $boutique);
        return $this->render('boutique/show.html.twig', [
            'boutique' => $boutique,
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_boutique_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Boutique $boutique, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $boutique);
        $form = $this->createForm(BoutiqueType::class, $boutique);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_boutique_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('boutique/edit.html.twig', [
            'boutique' => $boutique,
            'form' => $form,
        ]);
    }
}
