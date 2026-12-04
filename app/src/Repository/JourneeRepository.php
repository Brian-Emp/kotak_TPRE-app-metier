<?php

namespace App\Repository;

use App\Entity\Boutique;
use App\Entity\Journee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Journee>
 */
class JourneeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Journee::class);
    }

    public function findParBoutiqueEtDate(Boutique $boutique, \DateTimeImmutable $date): ?Journee
    {
        return $this->createQueryBuilder('j')
            ->andWhere('j.boutique = :boutique')
            ->andWhere('j.date = :date')
            ->setParameter('boutique', $boutique->getId(), UuidType::NAME)
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
