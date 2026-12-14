<?php

namespace App\Repository;

use App\Entity\Boutique;
use App\Entity\Organisation;
use App\Entity\Produit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Produit>
 */
class ProduitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Produit::class);
    }

    public function findByOrganisation(Organisation $organisation): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.rayon', 'r')
            ->join('r.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->orderBy('b.nom')
            ->addOrderBy('r.libelle')
            ->addOrderBy('p.libelle')
            ->getQuery()
            ->getResult();
    }

    public function findActifsParBoutique(Boutique $boutique): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.rayon', 'r')
            ->andWhere('r.boutique = :boutique')
            ->andWhere('p.actif = true')
            ->setParameter('boutique', $boutique->getId(), UuidType::NAME)
            ->orderBy('r.libelle')
            ->addOrderBy('p.libelle')
            ->getQuery()
            ->getResult();
    }
}
