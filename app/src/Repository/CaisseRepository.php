<?php

namespace App\Repository;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Enum\EtatSession;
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

    // caisses actives, libres (sans session ouverte) si demandé ; sans boutique, toutes celles de l'organisation
    public function findPourOuverture(Organisation $organisation, ?Boutique $boutique, bool $libresSeulement): array
    {
        $qb = $this->createQueryBuilder('c')
            ->join('c.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->andWhere('c.actif = true')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->orderBy('b.nom')
            ->addOrderBy('c.libelle');

        if ($libresSeulement) {
            $qb->leftJoin(SessionCaisse::class, 's', 'WITH', 's.caisse = c AND s.etat = :ouverte')
                ->andWhere('s.id IS NULL')
                ->setParameter('ouverte', EtatSession::Ouverte);
        }

        if ($boutique !== null) {
            $qb->andWhere('c.boutique = :boutique')
                ->setParameter('boutique', $boutique->getId(), UuidType::NAME);
        }

        return $qb->getQuery()->getResult();
    }
}
