<?php

namespace App\Service;

use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use Doctrine\ORM\EntityManagerInterface;

class ClotureSession
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function cloturer(SessionCaisse $session, Utilisateur $auteur): void
    {
        if ($session->getEtat() !== EtatSession::Comptee) {
            throw new RegleMetierException('Seule une session comptée peut être clôturée.', 409);
        }

        $organisation = $session->getCaisse()->getBoutique()->getOrganisation();
        $estGerante = in_array('ROLE_GERANTE', $auteur->getRoles(), true) && $auteur->getOrganisation() === $organisation;
        if ($session->getUtilisateur() !== $auteur && !$estGerante) {
            throw new RegleMetierException('Seul le titulaire de la session ou une gérante peut la clôturer.', 403);
        }

        $session->setEtat(EtatSession::Cloturee);
        $session->setClotureeLe(new \DateTimeImmutable());
        $this->entityManager->flush();
    }
}
