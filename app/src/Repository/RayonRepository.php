<?php

namespace App\Repository;

use App\Entity\Rayon;
use App\Entity\Organisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Rayon>
 */
class RayonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Rayon::class);
    }

    public function findByOrganisation(Organisation $organisation): array
    {
        return $this->createQueryBuilder('r')
            ->join('r.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->setParameter('organisation', $organisation)
            ->orderBy('b.nom')
            ->addOrderBy('r.libelle')
            ->getQuery()
            ->getResult();
    }
}