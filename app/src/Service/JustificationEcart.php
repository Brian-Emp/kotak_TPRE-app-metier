<?php

namespace App\Service;

use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use App\Repository\ComptageRepository;
use Doctrine\ORM\EntityManagerInterface;

class JustificationEcart
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ComptageRepository $comptageRepository,
    ) {
    }

    public function justifier(SessionCaisse $session, Utilisateur $auteur, string $motif): void
    {
        if ($session->getEtat() !== EtatSession::Bloquee) {
            throw new RegleMetierException('Seule une session bloquée peut être justifiée.', 409);
        }

        $comptage = $this->comptageRepository->findParSession($session);
        if ($comptage === null) {
            throw new RegleMetierException('Aucun comptage déclaré pour cette session.', 409);
        }

        // RM-07 : personne ne justifie son propre écart
        if ($comptage->getDeclarePar() === $auteur) {
            throw new RegleMetierException('Vous ne pouvez pas justifier votre propre écart.', 403);
        }

        $boutique = $session->getCaisse()->getBoutique();
        $estGerante = in_array('ROLE_GERANTE', $auteur->getRoles(), true) && $auteur->getOrganisation() === $boutique->getOrganisation();
        $estResponsable = in_array('ROLE_RESPONSABLE', $auteur->getRoles(), true) && $auteur->getBoutique() === $boutique;
        if (!$estGerante && !$estResponsable) {
            throw new RegleMetierException('Seul un responsable de la boutique ou une gérante peut justifier un écart.', 403);
        }

        // l'écart d'un responsable ou d'une gérante ne peut être justifié que par une gérante
        $rolesDeclarant = $comptage->getDeclarePar()->getRoles();
        $declarantEncadrant = in_array('ROLE_RESPONSABLE', $rolesDeclarant, true) || in_array('ROLE_GERANTE', $rolesDeclarant, true);
        if ($declarantEncadrant && !$estGerante) {
            throw new RegleMetierException('L\'écart d\'un responsable ou d\'une gérante ne peut être justifié que par une gérante.', 403);
        }

        $motif = trim($motif);
        if ($motif === '') {
            throw new RegleMetierException('Le motif de la justification est obligatoire.');
        }
        if (mb_strlen($motif) > 255) {
            throw new RegleMetierException('Le motif ne doit pas dépasser 255 caractères.');
        }

        $maintenant = new \DateTimeImmutable();
        $comptage->justifier($auteur, $motif, $maintenant);
        $session->setEtat(EtatSession::Cloturee);
        $session->setClotureeLe($maintenant);
        $this->entityManager->flush();
    }
}
