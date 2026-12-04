<?php

namespace App\Repository;

use App\Entity\MouvementCaisse;
use App\Entity\SessionCaisse;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<MouvementCaisse>
 */
class MouvementCaisseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MouvementCaisse::class);
    }

    public function findParSession(SessionCaisse $session): array
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.session = :session')
            ->setParameter('session', $session->getId(), UuidType::NAME)
            ->orderBy('m.horodatage')
            ->getQuery()
            ->getResult();
    }
}
