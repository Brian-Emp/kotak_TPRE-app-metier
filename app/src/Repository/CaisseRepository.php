<?php

namespace App\Repository;

use App\Entity\Caisse;
use App\Entity\Organisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Caisse>
 */
class CaisseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Caisse::class);
    }

    public function findByOrganisation(Organisation $organisation): array
    {
        return $this->createQueryBuilder('c')
            ->join('c.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->orderBy('b.nom')
            ->addOrderBy('c.libelle')
            ->getQuery()
            ->getResult();
    }
}
