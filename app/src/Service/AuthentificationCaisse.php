<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Exception\RegleMetierException;
use App\Repository\CaisseRepository;

class AuthentificationCaisse
{
    public function __construct(private CaisseRepository $caisseRepository)
    {
    }

    // en-tête attendu : "Bearer <jeton>" ; on cherche la caisse par l'empreinte SHA-256 du jeton
    public function caisseDepuisEntete(?string $entete): Caisse
    {
        $caisse = null;
        if ($entete !== null && str_starts_with($entete, 'Bearer ')) {
            $jeton = trim(substr($entete, 7));
            if ($jeton !== '') {
                $caisse = $this->caisseRepository->findOneBy(['jetonApiHash' => hash('sha256', $jeton)]);
            }
        }

        if ($caisse === null || !$caisse->isActif()) {
            throw new RegleMetierException('Jeton d\'API absent ou invalide, ou caisse inactive.', 401);
        }

        return $caisse;
    }
}
