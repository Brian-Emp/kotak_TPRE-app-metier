<?php

namespace App\Repository;

use App\Entity\Organisation;
use App\Entity\Rayon;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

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
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->orderBy('b.nom')
            ->addOrderBy('r.libelle')
            ->getQuery()
            ->getResult();
    }
}
