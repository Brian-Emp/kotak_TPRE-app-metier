<?php

namespace App\Security\Voter;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\Produit;
use App\Entity\Rayon;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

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
        $user = $token->getUser();
        if (!$user instanceof Utilisateur) {
            return false;
        }

        // l'éditeur n'a pas d'organisation : aucun accès aux données des clients
        $orga = $user->getOrganisation();
        if ($orga === null) {
            return false;
        }

        $boutique = $this->boutiqueDe($subject);
        if ($subject instanceof Utilisateur) {
            $organisation = $subject->getOrganisation();
        } else {
            $organisation = $boutique->getOrganisation();
        }

        if ($organisation !== $orga) {
            return false;
        }

        // RM-06 : un responsable ou un caissier reste dans sa boutique ; la gérante voit toute l'organisation
        if ($user->getBoutique() !== null) {
            return $boutique === $user->getBoutique();
        }

        return true;
    }

    // boutique de l'objet (null pour un utilisateur sans boutique : gérante, comptable)
    private function boutiqueDe(mixed $subject): ?Boutique
    {
        return match (true) {
            $subject instanceof Boutique => $subject,
            $subject instanceof Produit => $subject->getRayon()->getBoutique(),
            $subject instanceof SessionCaisse => $subject->getCaisse()->getBoutique(),
            default => $subject->getBoutique(),
        };
    }
}
