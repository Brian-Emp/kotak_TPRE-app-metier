<?php

namespace App\Controller;

use App\Entity\Organisation;
use App\Entity\Utilisateur;
use App\Enum\EtatOrganisation;
use App\Form\NouvelleOrganisationType;
use App\Repository\OrganisationRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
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
    public function index(OrganisationRepository $organisationRepository): Response
    {
        return $this->render('editeur/index.html.twig', [
            'organisations' => $organisationRepository->findToutesParRaisonSociale(),
        ]);
    }

    #[Route('/organisations/{id}/etat', name: 'app_editeur_etat', methods: ['POST'])]
    public function changerEtat(Organisation $organisation, Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('etat' . $organisation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if ($organisation->getEtat() === EtatOrganisation::Active) {
            $organisation->setEtat(EtatOrganisation::Suspendue);
        } else {
            $organisation->setEtat(EtatOrganisation::Active);
        }

        $entityManager->flush();

        return $this->redirectToRoute('app_editeur');
    }

    #[Route('/organisations/nouvelle', name: 'app_editeur_nouvelle', methods: ['GET', 'POST'])]
    public function nouvelleOrganisation(Request $request, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher, OrganisationRepository $organisationRepository, UtilisateurRepository $utilisateurRepository): Response
    {
        $form = $this->createForm(NouvelleOrganisationType::class);
        $form->handleRequest($request);

        // ces deux valeurs sont uniques en base : un doublon est signalé dans le formulaire
        if ($form->isSubmitted()) {
            if ($organisationRepository->findOneBy(['identifiantClient' => $form->get('identifiantClient')->getData()]) !== null) {
                $form->get('identifiantClient')->addError(new FormError('Cet identifiant client est déjà utilisé.'));
            }
            if ($utilisateurRepository->findOneBy(['email' => $form->get('emailGerante')->getData()]) !== null) {
                $form->get('emailGerante')->addError(new FormError('Ce courriel est déjà utilisé.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = $form->getData();

            $organisation = new Organisation();
            $organisation->setRaisonSociale($donnees['raisonSociale']);
            $organisation->setIdentifiantClient($donnees['identifiantClient']);
            $organisation->setEtat(EtatOrganisation::Active);
            $organisation->setOuverteLe(new \DateTimeImmutable());
            $entityManager->persist($organisation);

            $gerante = new Utilisateur();
            $gerante->setNom($donnees['nomGerante']);
            $gerante->setEmail($donnees['emailGerante']);
            $gerante->setRoles(['ROLE_GERANTE']);
            $gerante->setActif(true);
            $gerante->setOrganisation($organisation);
            $gerante->setPassword($passwordHasher->hashPassword($gerante, $donnees['motDePasse']));
            $entityManager->persist($gerante);

            $entityManager->flush();

            $this->addFlash('succes', 'Organisation créée.');

            return $this->redirectToRoute('app_editeur');
        }

        return $this->render('editeur/nouvelle.html.twig', [
            'form' => $form,
        ]);
    }
}
