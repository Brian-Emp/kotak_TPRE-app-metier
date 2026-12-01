<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use App\Entity\Utilisateur;
use App\Enum\EtatOrganisation;

class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof Utilisateur) {
            return;
        }
        if (!$user->isActif()) {
            throw new CustomUserMessageAccountStatusException('Ce compte est désactivé.');
        }
        if ($user->getOrganisation() && $user->getOrganisation()->getEtat() !== EtatOrganisation::Active) {
            throw new CustomUserMessageAccountStatusException('Votre organisation est suspendue. Contactez Kotak.');
        }

    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}