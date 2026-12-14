<?php

namespace App\Repository;

use App\Entity\Organisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Organisation>
 */
class OrganisationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Organisation::class);
    }

    // toutes les organisations, désactivées comprises : sert au contrôle du journal
    public function findToutesParRaisonSociale(): array
    {
        return $this->createQueryBuilder('o')
            ->orderBy('o.raisonSociale')
            ->getQuery()
            ->getResult();
    }
}
