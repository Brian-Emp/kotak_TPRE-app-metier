<?php

namespace App\Controller;

use App\Entity\Caisse;
use App\Entity\Utilisateur;
use App\Form\CaisseType;
use App\Repository\CaisseRepository;
use App\Security\Voter\OrganisationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/caisses')]
#[IsGranted('ROLE_GERANTE')]
final class CaisseController extends AbstractController
{
    #[Route(name: 'app_caisse_index', methods: ['GET'])]
    public function index(CaisseRepository $caisseRepository, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->render('caisse/index.html.twig', [
            'caisses' => $caisseRepository->findByOrganisation($utilisateur->getOrganisation()),
        ]);
    }

    #[Route('/nouveau', name: 'app_caisse_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $caisse = new Caisse();
        $form = $this->createForm(CaisseType::class, $caisse, ['organisation' => $utilisateur->getOrganisation()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($caisse);
            $entityManager->flush();

            return $this->redirectToRoute('app_caisse_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('caisse/new.html.twig', [
            'caisse' => $caisse,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_caisse_show', methods: ['GET'])]
    public function show(Caisse $caisse): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $caisse);
        return $this->render('caisse/show.html.twig', [
            'caisse' => $caisse,
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_caisse_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Caisse $caisse, EntityManagerInterface $entityManager, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $caisse);
        $form = $this->createForm(CaisseType::class, $caisse, ['organisation' => $utilisateur->getOrganisation()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_caisse_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('caisse/edit.html.twig', [
            'caisse' => $caisse,
            'form' => $form,
        ]);
    }
}
