<?php

namespace App\Controller;

use App\Entity\Rayon;
use App\Entity\Utilisateur;
use App\Form\RayonType;
use App\Repository\RayonRepository;
use App\Security\Voter\OrganisationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/rayons')]
#[IsGranted('ROLE_GERANTE')]
final class RayonController extends AbstractController
{
    #[Route(name: 'app_rayon_index', methods: ['GET'])]
    public function index(RayonRepository $rayonRepository, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->render('rayon/index.html.twig', [
            'rayons' => $rayonRepository->findByOrganisation($utilisateur->getOrganisation()),
        ]);
    }

    #[Route('/nouveau', name: 'app_rayon_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $rayon = new Rayon();
        $form = $this->createForm(RayonType::class, $rayon, ['organisation' => $utilisateur->getOrganisation()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($rayon);
            $entityManager->flush();

            return $this->redirectToRoute('app_rayon_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('rayon/new.html.twig', [
            'rayon' => $rayon,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_rayon_show', methods: ['GET'])]
    public function show(Rayon $rayon): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $rayon);
        return $this->render('rayon/show.html.twig', [
            'rayon' => $rayon,
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_rayon_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Rayon $rayon, EntityManagerInterface $entityManager, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $rayon);
        $form = $this->createForm(RayonType::class, $rayon, ['organisation' => $utilisateur->getOrganisation()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_rayon_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('rayon/edit.html.twig', [
            'rayon' => $rayon,
            'form' => $form,
        ]);
    }
}
