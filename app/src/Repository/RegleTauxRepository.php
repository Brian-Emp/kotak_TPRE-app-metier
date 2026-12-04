<?php

namespace App\Repository;

use App\Entity\CategorieFiscale;
use App\Entity\RegleTaux;
use App\Enum\ModeConsommation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<RegleTaux>
 */
class RegleTauxRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RegleTaux::class);
    }

    public function findPourCategorieEtMode(CategorieFiscale $categorie, ModeConsommation $mode): ?RegleTaux
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.categorieFiscale = :categorie')
            ->andWhere('r.mode = :mode')
            ->setParameter('categorie', $categorie->getId(), UuidType::NAME)
            ->setParameter('mode', $mode)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
