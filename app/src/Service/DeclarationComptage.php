<?php

namespace App\Service;

use App\Entity\Comptage;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use Doctrine\ORM\EntityManagerInterface;

class DeclarationComptage
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CalculTheorique $calculTheorique,
    ) {
    }

    public function declarer(SessionCaisse $session, Utilisateur $auteur, int $compte): Comptage
    {
        if ($session->getEtat() !== EtatSession::Ouverte) {
            throw new RegleMetierException('Le comptage ne peut être déclaré que sur une session ouverte.', 409);
        }

        $organisation = $session->getCaisse()->getBoutique()->getOrganisation();
        $estGerante = in_array('ROLE_GERANTE', $auteur->getRoles(), true) && $auteur->getOrganisation() === $organisation;
        if ($session->getUtilisateur() !== $auteur && !$estGerante) {
            throw new RegleMetierException('Seul le titulaire de la session ou une gérante peut déclarer le comptage.', 403);
        }

        if ($compte < 0) {
            throw new RegleMetierException('Le montant compté ne peut pas être négatif.');
        }

        // le théorique est figé : les opérations suivantes ne le changeront plus
        $comptage = new Comptage($session, $this->calculTheorique->theorique($session), $compte, $auteur, new \DateTimeImmutable());

        // RM-03 : au-delà du seuil de la boutique (strictement), la session est bloquée
        if (abs($comptage->getEcart()) > $session->getCaisse()->getBoutique()->getSeuilEcart()) {
            $session->setEtat(EtatSession::Bloquee);
        } else {
            $session->setEtat(EtatSession::Comptee);
        }

        $this->entityManager->persist($comptage);
        $this->entityManager->flush();

        return $comptage;
    }
}
