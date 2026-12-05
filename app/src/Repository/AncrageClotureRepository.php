<?php

namespace App\Repository;

use App\Entity\AncrageCloture;
use App\Entity\Caisse;
use App\Enum\ChaineJournal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<AncrageCloture>
 */
class AncrageClotureRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AncrageCloture::class);
    }

    // une ligne par clôture : [numero, condense, date]
    public function findParCaisseEtChaine(Caisse $caisse, ChaineJournal $chaine): array
    {
        return $this->createQueryBuilder('a')
            ->select('a.dernierNumero AS numero, a.dernierCondense AS condense, j.date AS date')
            ->join('a.journee', 'j')
            ->andWhere('a.caisse = :caisse')
            ->andWhere('a.chaine = :chaine')
            ->setParameter('caisse', $caisse->getId(), UuidType::NAME)
            ->setParameter('chaine', $chaine)
            ->orderBy('a.dernierNumero')
            ->getQuery()
            ->getArrayResult();
    }
}
