<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// état de santé, appelé par scripts/sante.sh : l'application répond et la base est joignable
// l'âge de la dernière sauvegarde est contrôlé par le script, le conteneur php n'a pas accès à leur dossier
#[IsGranted('PUBLIC_ACCESS')]
final class SanteController extends AbstractController
{
    #[Route('/sante', name: 'app_sante', methods: ['GET'])]
    public function sante(Connection $connection): JsonResponse
    {
        try {
            $connection->executeQuery('SELECT 1');
        } catch (Exception) {
            return $this->json(['application' => 'ok', 'base' => 'injoignable'], 503);
        }

        return $this->json(['application' => 'ok', 'base' => 'ok']);
    }
}
