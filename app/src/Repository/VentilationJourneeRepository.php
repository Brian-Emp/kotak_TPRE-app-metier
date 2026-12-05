<?php

namespace App\Repository;

use App\Entity\Boutique;
use App\Entity\Journee;
use App\Entity\Organisation;
use App\Entity\VentilationJournee;
use App\Enum\EtatJournee;
use App\Enum\TypeVentilation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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

    // ventilations par taux des journées clôturées de la période ; avec une boutique, seulement celle-ci
    public function findTauxPourPeriode(Organisation $organisation, ?Boutique $boutique, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $qb = $this->createQueryBuilder('v')
            ->addSelect('j', 'b')
            ->join('v.journee', 'j')
            ->join('j.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->andWhere('j.etat = :cloturee')
            ->andWhere('v.type = :taux')
            ->andWhere('j.date BETWEEN :du AND :au')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->setParameter('cloturee', EtatJournee::Cloturee)
            ->setParameter('taux', TypeVentilation::Taux)
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE)
            ->orderBy('j.date')
            ->addOrderBy('b.nom')
            ->addOrderBy('v.tauxValeur');

        if ($boutique !== null) {
            $qb->andWhere('j.boutique = :boutique')
                ->setParameter('boutique', $boutique->getId(), UuidType::NAME);
        }

        return $qb->getQuery()->getResult();
    }
}
