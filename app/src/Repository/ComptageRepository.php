<?php

namespace App\Repository;

use App\Entity\Boutique;
use App\Entity\Comptage;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Enum\EtatSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Comptage>
 */
class ComptageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Comptage::class);
    }

    public function findParSession(SessionCaisse $session): ?Comptage
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.session = :session')
            ->setParameter('session', $session->getId(), UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // comptages des sessions bloquées ; sans boutique, toute l'organisation (gérante)
    public function findBloquesPour(Organisation $organisation, ?Boutique $boutique): array
    {
        $qb = $this->createQueryBuilder('c')
            ->join('c.session', 's')
            ->join('s.caisse', 'ca')
            ->join('ca.boutique', 'b')
            ->andWhere('s.etat = :bloquee')
            ->andWhere('b.organisation = :organisation')
            ->setParameter('bloquee', EtatSession::Bloquee)
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->orderBy('c.declareLe');

        if ($boutique !== null) {
            $qb->andWhere('ca.boutique = :boutique')
                ->setParameter('boutique', $boutique->getId(), UuidType::NAME);
        }

        return $qb->getQuery()->getResult();
    }
}
