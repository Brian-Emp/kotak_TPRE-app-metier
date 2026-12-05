<?php

namespace App\Repository;

use App\Entity\Boutique;
use App\Entity\Journee;
use App\Entity\Organisation;
use App\Enum\EtatJournee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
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

    public function findNonClotureesPour(Organisation $organisation, ?Boutique $boutique): array
    {
        return $this->requetePerimetre($organisation, $boutique)
            ->andWhere('j.etat = :etat')
            ->setParameter('etat', EtatJournee::Ouverte)
            ->orderBy('j.date')
            ->addOrderBy('b.nom')
            ->getQuery()
            ->getResult();
    }

    // une page de journées clôturées, de la plus récente à la plus ancienne ; boutique et auteur chargés avec
    public function findClotureesPage(Organisation $organisation, ?Boutique $boutique, int $page, int $parPage): array
    {
        return $this->requetePerimetre($organisation, $boutique)
            ->addSelect('b', 'u')
            ->leftJoin('j.clotureePar', 'u')
            ->andWhere('j.etat = :etat')
            ->setParameter('etat', EtatJournee::Cloturee)
            ->orderBy('j.date', 'DESC')
            ->addOrderBy('b.nom')
            ->setFirstResult(($page - 1) * $parPage)
            ->setMaxResults($parPage)
            ->getQuery()
            ->getResult();
    }

    public function compterCloturees(Organisation $organisation, ?Boutique $boutique): int
    {
        return (int) $this->requetePerimetre($organisation, $boutique)
            ->select('COUNT(j.id)')
            ->andWhere('j.etat = :etat')
            ->setParameter('etat', EtatJournee::Cloturee)
            ->getQuery()
            ->getSingleScalarResult();
    }

    // journées de l'organisation ; avec une boutique, seulement celles de cette boutique
    private function requetePerimetre(Organisation $organisation, ?Boutique $boutique): QueryBuilder
    {
        $qb = $this->createQueryBuilder('j')
            ->join('j.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME);

        if ($boutique !== null) {
            $qb->andWhere('j.boutique = :boutique')
                ->setParameter('boutique', $boutique->getId(), UuidType::NAME);
        }

        return $qb;
    }

    // journées de toutes les boutiques de l'organisation à une date
    public function findParOrganisationEtDate(Organisation $organisation, \DateTimeImmutable $date): array
    {
        return $this->requetePerimetre($organisation, null)
            ->andWhere('j.date = :date')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }
}
