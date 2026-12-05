<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// numéro de page lu dans ?page= : un entier à partir de 1, sinon la page n'existe pas (404)
class Pagination
{
    public const PAR_PAGE = 30;

    public function lirePage(Request $request): int
    {
        $page = $request->query->getString('page', '1');
        if (!ctype_digit($page) || strlen($page) > 6 || (int) $page < 1) {
            throw new NotFoundHttpException('Numéro de page invalide.');
        }

        return (int) $page;
    }

    // au moins une page, même vide ; au-delà de la dernière, 404
    public function nombrePages(int $page, int $nombreLignes): int
    {
        $nombrePages = max(1, intdiv($nombreLignes + self::PAR_PAGE - 1, self::PAR_PAGE));
        if ($page > $nombrePages) {
            throw new NotFoundHttpException('Cette page n\'existe pas.');
        }

        return $nombrePages;
    }
}
