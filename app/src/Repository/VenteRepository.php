<?php

namespace App\Repository;

use App\Entity\SessionCaisse;
use App\Entity\Vente;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Vente>
 */
class VenteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vente::class);
    }

    public function findParSession(SessionCaisse $session): array
    {
        return $this->createQueryBuilder('v')
            ->andWhere('v.session = :session')
            ->setParameter('session', $session->getId(), UuidType::NAME)
            ->orderBy('v.horodatage')
            ->getQuery()
            ->getResult();
    }

    public function findAnnulationDe(Vente $vente): ?Vente
    {
        return $this->createQueryBuilder('v')
            ->andWhere('v.venteAnnulee = :vente')
            ->setParameter('vente', $vente->getId(), UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
