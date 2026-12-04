<?php

namespace App\Security\Voter;

use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\Produit;
use App\Entity\Rayon;
use App\Entity\SessionCaisse;

final class OrganisationVoter extends Voter
{
    public const ACCES = 'ACCES';


    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ACCES && (
            $subject instanceof Boutique
            || $subject instanceof Rayon
            || $subject instanceof Utilisateur
            || $subject instanceof Caisse
            || $subject instanceof Produit
            || $subject instanceof SessionCaisse
            || $subject instanceof Journee
        );
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        //check user login
        $user = $token->getUser();
        if (!$user instanceof Utilisateur) {
            return false;
        }

        //check for editeur
        $orga = $user->getOrganisation();
        if ($orga === null) {
            return false;
        }
        return match (true) {
            $subject instanceof Boutique => $subject->getOrganisation() === $orga,
            $subject instanceof Rayon => $subject->getBoutique()->getOrganisation() === $orga,
            $subject instanceof Utilisateur => $subject->getOrganisation() === $orga,
            $subject instanceof Caisse => $subject->getBoutique()->getOrganisation() === $orga,
            $subject instanceof Produit => $subject->getRayon()->getBoutique()->getOrganisation() === $orga,
            $subject instanceof SessionCaisse => $subject->getCaisse()->getBoutique()->getOrganisation() === $orga,
            $subject instanceof Journee => $subject->getBoutique()->getOrganisation() === $orga,
            default => false,
        };
    }
}
