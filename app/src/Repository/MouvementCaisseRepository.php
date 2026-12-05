<?php

namespace App\Repository;

use App\Entity\Caisse;
use App\Entity\MouvementCaisse;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Enum\EtatSession;
use App\Enum\TypeMouvement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<MouvementCaisse>
 */
class MouvementCaisseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MouvementCaisse::class);
    }

    // toute la chaîne de la caisse, par numéro croissant, lue au fur et à mesure (sans tout charger en mémoire)
    public function parcourirLaChaine(Caisse $caisse): iterable
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.caisse = :caisse')
            ->setParameter('caisse', $caisse->getId(), UuidType::NAME)
            ->orderBy('m.numero')
            ->getQuery()
            ->toIterable();
    }

    // dernière écriture de la chaîne de la caisse, à lire sous le verrou de la caisse
    public function findDerniereDeLaCaisse(Caisse $caisse): ?MouvementCaisse
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.caisse = :caisse')
            ->setParameter('caisse', $caisse->getId(), UuidType::NAME)
            ->orderBy('m.numero', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findParSession(SessionCaisse $session): array
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.session = :session')
            ->setParameter('session', $session->getId(), UuidType::NAME)
            ->orderBy('m.horodatage')
            ->getQuery()
            ->getResult();
    }

    // une ligne par session non clôturée de l'organisation : [session, solde] (appoints moins prélèvements)
    public function soldesParSessionNonCloturee(Organisation $organisation): array
    {
        return $this->createQueryBuilder('m')
            ->select('s.id AS session, SUM(CASE WHEN m.type = :appoint THEN m.montant ELSE 0 - m.montant END) AS solde')
            ->join('m.session', 's')
            ->join('s.caisse', 'c')
            ->join('c.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->andWhere('s.etat != :cloturee')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->setParameter('cloturee', EtatSession::Cloturee)
            ->setParameter('appoint', TypeMouvement::Appoint)
            ->groupBy('s.id')
            ->getQuery()
            ->getArrayResult();
    }
}
