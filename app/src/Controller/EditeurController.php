<?php

namespace App\Controller;

use App\Entity\Organisation;
use App\Entity\Utilisateur;
use App\Enum\EtatOrganisation;
use App\Form\NouvelleOrganisationType;
use App\Repository\OrganisationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EDITEUR')]
#[Route('/editeur')]
final class EditeurController extends AbstractController
{
    #[Route('', name: 'app_editeur')]
    public function index(OrganisationRepository $repository): Response
    {
        return $this->render('editeur/index.html.twig', [
            'organisations' => $repository->findAll(),
        ]);
    }

    #[Route('/organisations/{id}/etat', name: 'app_editeur_etat', methods: ['POST'])]
    public function changerEtat(Organisation $organisation, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('etat' . $organisation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if ($organisation->getEtat() === EtatOrganisation::Active) {
            $organisation->setEtat(EtatOrganisation::Suspendue);
        } else {
            $organisation->setEtat(EtatOrganisation::Active);
        }

        // Pas de persist : Doctrine suit déjà l'objet
        $em->flush();

        return $this->redirectToRoute('app_editeur');
    }

    #[Route('/organisations/nouvelle', name: 'app_editeur_nouvelle', methods: ['GET', 'POST'])]
    public function nouvelleOrganisation(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        $form = $this->createForm(NouvelleOrganisationType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = $form->getData();

            $organisation = new Organisation();
            $organisation->setRaisonSociale($donnees['raisonSociale']);
            $organisation->setIdentifiantClient($donnees['identifiantClient']);
            $organisation->setEtat(EtatOrganisation::Active);
            $organisation->setOuverteLe(new \DateTimeImmutable());
            $em->persist($organisation);

            $gerante = new Utilisateur();
            $gerante->setNom($donnees['nomGerante']);
            $gerante->setEmail($donnees['emailGerante']);
            $gerante->setRoles(['ROLE_GERANTE']);
            $gerante->setActif(true);
            $gerante->setOrganisation($organisation);
            $gerante->setPassword($hasher->hashPassword($gerante, $donnees['motDePasse']));
            $em->persist($gerante);

            $em->flush();

            $this->addFlash('succes', 'Organisation créée.');

            return $this->redirectToRoute('app_editeur');
        }

        return $this->render('editeur/nouvelle.html.twig', [
            'form' => $form,
        ]);
    }
}