<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AccueilController extends AbstractController
{
    // pas de page d'accueil : chaque rôle arrive sur la première rubrique de son menu
    #[Route('/', name: 'app_accueil')]
    #[IsGranted('ROLE_USER')]
    public function index(): Response
    {
        $route = match (true) {
            $this->isGranted('ROLE_EDITEUR') => 'app_editeur',
            $this->isGranted('ROLE_GERANTE') => 'app_tableau_de_bord',
            $this->isGranted('ROLE_CAISSIER') => 'app_ma_caisse',
            default => 'app_clotures',
        };

        return $this->redirectToRoute($route);
    }
}
