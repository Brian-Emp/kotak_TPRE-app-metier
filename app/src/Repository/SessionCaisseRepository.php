<?php

namespace App\Repository;

use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<SessionCaisse>
 */
class SessionCaisseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SessionCaisse::class);
    }

    public function findOuverteParCaisse(Caisse $caisse): ?SessionCaisse
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.caisse = :caisse')
            ->andWhere('s.etat = :etat')
            ->setParameter('caisse', $caisse->getId(), UuidType::NAME)
            ->setParameter('etat', EtatSession::Ouverte)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // session ouverte, comptée ou bloquée : tant qu'elle n'est pas clôturée, l'utilisateur ne peut pas en ouvrir une autre
    public function findNonClotureeParUtilisateur(Utilisateur $utilisateur): ?SessionCaisse
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.utilisateur = :utilisateur')
            ->andWhere('s.etat != :cloturee')
            ->setParameter('utilisateur', $utilisateur->getId(), UuidType::NAME)
            ->setParameter('cloturee', EtatSession::Cloturee)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findParJournee(Journee $journee): array
    {
        return $this->createQueryBuilder('s')
            ->join('s.caisse', 'c')
            ->andWhere('s.journee = :journee')
            ->setParameter('journee', $journee->getId(), UuidType::NAME)
            ->orderBy('c.libelle')
            ->addOrderBy('s.ouverteLe')
            ->getQuery()
            ->getResult();
    }

    // sessions ouvertes, comptées ou bloquées de l'organisation, avec caisse et utilisateur en une requête
    public function findNonClotureesParOrganisation(Organisation $organisation): array
    {
        return $this->createQueryBuilder('s')
            ->addSelect('c', 'u')
            ->join('s.caisse', 'c')
            ->join('c.boutique', 'b')
            ->join('s.utilisateur', 'u')
            ->andWhere('b.organisation = :organisation')
            ->andWhere('s.etat != :cloturee')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->setParameter('cloturee', EtatSession::Cloturee)
            ->orderBy('s.ouverteLe')
            ->getQuery()
            ->getResult();
    }
}
