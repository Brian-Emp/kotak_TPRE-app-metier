<?php

namespace App\Service;

use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatJournee;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use App\Repository\JourneeRepository;
use App\Repository\SessionCaisseRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

class OuvertureSession
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SessionCaisseRepository $sessionCaisseRepository,
        private JourneeRepository $journeeRepository,
    ) {
    }

    public function ouvrir(Caisse $caisse, Utilisateur $utilisateur, int $fondInitial): SessionCaisse
    {
        if (!$caisse->isActif()) {
            throw new RegleMetierException('La caisse ' . $caisse->getLibelle() . ' est désactivée.');
        }

        $sessionDeLaCaisse = $this->sessionCaisseRepository->findOuverteParCaisse($caisse);
        if ($sessionDeLaCaisse !== null) {
            throw new RegleMetierException(sprintf(
                'La caisse %s est déjà ouverte par %s depuis %s.',
                $caisse->getLibelle(),
                $sessionDeLaCaisse->getUtilisateur()->getNom(),
                $sessionDeLaCaisse->getOuverteLe()->format('H\hi'),
            ));
        }

        $sessionDeLUtilisateur = $this->sessionCaisseRepository->findNonClotureeParUtilisateur($utilisateur);
        if ($sessionDeLUtilisateur !== null && $sessionDeLUtilisateur->getEtat() === EtatSession::Ouverte) {
            throw new RegleMetierException(sprintf(
                'Vous avez déjà une session ouverte sur %s depuis %s.',
                $sessionDeLUtilisateur->getCaisse()->getLibelle(),
                $sessionDeLUtilisateur->getOuverteLe()->format('H\hi'),
            ));
        }
        if ($sessionDeLUtilisateur !== null) {
            $etat = $sessionDeLUtilisateur->getEtat() === EtatSession::Comptee ? 'comptée' : 'bloquée';
            throw new RegleMetierException(sprintf(
                'Votre session sur %s est %s et pas encore clôturée : vous ne pouvez pas en ouvrir une autre.',
                $sessionDeLUtilisateur->getCaisse()->getLibelle(),
                $etat,
            ));
        }

        if ($fondInitial < 0) {
            throw new RegleMetierException('Le fond de caisse ne peut pas être négatif.');
        }

        $maintenant = new \DateTimeImmutable();
        $aujourdhui = $maintenant->setTime(0, 0);

        $journee = $this->journeeRepository->findParBoutiqueEtDate($caisse->getBoutique(), $aujourdhui);
        if ($journee === null) {
            $journee = new Journee();
            $journee->setBoutique($caisse->getBoutique());
            $journee->setDate($aujourdhui);
            $journee->setEtat(EtatJournee::Ouverte);
            $this->entityManager->persist($journee);
        } elseif ($journee->getEtat() === EtatJournee::Cloturee) {
            throw new RegleMetierException(sprintf(
                'La journée du %s est déjà clôturée pour la boutique %s.',
                $journee->getDate()->format('d/m/Y'),
                $caisse->getBoutique()->getNom(),
            ));
        }

        $session = new SessionCaisse();
        $session->setCaisse($caisse);
        $session->setUtilisateur($utilisateur);
        $session->setJournee($journee);
        $session->setOuverteLe($maintenant);
        $session->setFondInitial($fondInitial);
        $session->setEtat(EtatSession::Ouverte);
        $this->entityManager->persist($session);

        // deux ouvertures au même moment : l'index unique de la base refuse la seconde
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new RegleMetierException('Une autre session vient d\'être ouverte sur cette caisse ou à votre nom. Rechargez la page.', 409, $e);
        }

        return $session;
    }
}
