<?php

namespace App\Security;

use App\Entity\Utilisateur;
use App\Enum\EtatOrganisation;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

// contrôles faits après la vérification du mot de passe : un inconnu n'apprend rien sur l'état d'un compte
class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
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
}
