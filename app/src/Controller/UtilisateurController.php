<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Form\UtilisateurType;
use App\Repository\SessionCaisseRepository;
use App\Repository\UtilisateurRepository;
use App\Security\Voter\OrganisationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/utilisateurs')]
#[IsGranted('ROLE_GERANTE')]
final class UtilisateurController extends AbstractController
{
    #[Route(name: 'app_utilisateur_index', methods: ['GET'])]
    public function index(UtilisateurRepository $utilisateurRepository, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->render('utilisateur/index.html.twig', [
            'utilisateurs' => $utilisateurRepository->findByOrganisation($utilisateur->getOrganisation()),
        ]);
    }

    #[Route('/nouveau', name: 'app_utilisateur_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $nouvelUtilisateur = new Utilisateur();
        $form = $this->createForm(UtilisateurType::class, $nouvelUtilisateur, [
            'organisation' => $utilisateur->getOrganisation(),
            'creation' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->verifierBoutique($form);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $nouvelUtilisateur->setOrganisation($utilisateur->getOrganisation());
            $nouvelUtilisateur->setRoles([$form->get('role')->getData()]);
            $nouvelUtilisateur->setPassword($passwordHasher->hashPassword($nouvelUtilisateur, $form->get('motDePasse')->getData()));
            $entityManager->persist($nouvelUtilisateur);
            $entityManager->flush();

            return $this->redirectToRoute('app_utilisateur_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('utilisateur/new.html.twig', [
            'utilisateur' => $nouvelUtilisateur,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_utilisateur_show', methods: ['GET'])]
    public function show(Utilisateur $utilisateur): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $utilisateur);
        return $this->render('utilisateur/show.html.twig', [
            'utilisateur' => $utilisateur,
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_utilisateur_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Utilisateur $utilisateur, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher, SessionCaisseRepository $sessionCaisseRepository, #[CurrentUser] Utilisateur $utilisateurConnecte): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::ACCES, $utilisateur);
        $form = $this->createForm(UtilisateurType::class, $utilisateur, [
            'organisation' => $utilisateurConnecte->getOrganisation(),
        ]);

        // rôle actuel, sans ROLE_USER ajouté automatiquement
        $roles = array_values(array_diff($utilisateur->getRoles(), ['ROLE_USER']));
        $roleAvant = $roles[0] ?? null;
        $boutiqueAvant = $utilisateur->getBoutique();
        $form->get('role')->setData($roleAvant);

        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->verifierBoutique($form);
            $role = $form->get('role')->getData();

            // une session non clôturée bloquerait la journée si son titulaire ne pouvait plus la clôturer
            $session = $sessionCaisseRepository->findNonClotureeParUtilisateur($utilisateur);
            if ($session !== null && (!$utilisateur->isActif() || $role !== $roleAvant || $utilisateur->getBoutique() !== $boutiqueAvant)) {
                $form->addError(new FormError(sprintf('%s a une session non clôturée sur %s : elle doit d\'abord être clôturée.', $utilisateur->getNom(), $session->getCaisse()->getLibelle())));
            }

            if ($utilisateur === $utilisateurConnecte && ($role !== 'ROLE_GERANTE' || !$utilisateur->isActif())) {
                $form->addError(new FormError('Vous ne pouvez ni changer votre propre rôle ni désactiver votre propre compte.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $utilisateur->setRoles([$form->get('role')->getData()]);
            $motDePasse = $form->get('motDePasse')->getData();
            if ($motDePasse) {
                $utilisateur->setPassword($passwordHasher->hashPassword($utilisateur, $motDePasse));
            }
            $entityManager->flush();

            return $this->redirectToRoute('app_utilisateur_index', [], Response::HTTP_SEE_OTHER);
        }

        // sa propre fiche refusée : l'utilisateur connecté reprend les valeurs de la base,
        // sinon un courriel saisi mais refusé serait gardé en session et le déconnecterait
        if ($form->isSubmitted() && $utilisateur === $utilisateurConnecte) {
            $entityManager->refresh($utilisateur);
        }

        return $this->render('utilisateur/edit.html.twig', [
            'utilisateur' => $utilisateur,
            'form' => $form,
        ]);
    }

    // la boutique dépend du rôle choisi
    private function verifierBoutique(FormInterface $form): void
    {
        $role = $form->get('role')->getData();
        $boutique = $form->get('boutique')->getData();

        if (in_array($role, ['ROLE_RESPONSABLE', 'ROLE_CAISSIER']) && $boutique === null) {
            $form->get('boutique')->addError(new FormError('La boutique est obligatoire pour un responsable ou un caissier.'));
        }
        if (in_array($role, ['ROLE_GERANTE', 'ROLE_COMPTABLE']) && $boutique !== null) {
            $form->get('boutique')->addError(new FormError('Une gérante ou un comptable ne doit pas être rattaché à une boutique.'));
        }
    }
}
