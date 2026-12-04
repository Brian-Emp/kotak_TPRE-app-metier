<?php

namespace App\Repository;

use App\Entity\Journee;
use App\Entity\VentilationJournee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<VentilationJournee>
 */
class VentilationJourneeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VentilationJournee::class);
    }

    public function findParJournee(Journee $journee): array
    {
        return $this->createQueryBuilder('v')
            ->andWhere('v.journee = :journee')
            ->setParameter('journee', $journee->getId(), UuidType::NAME)
            ->orderBy('v.type')
            ->addOrderBy('v.tauxValeur')
            ->addOrderBy('v.libelle')
            ->getQuery()
            ->getResult();
    }
}
