<?php

namespace App\Repository;

use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Vente;
use App\Enum\EtatSession;
use App\Enum\MoyenPaiement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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

    // toute la chaîne de la caisse, par numéro croissant, lue au fur et à mesure (sans tout charger en mémoire)
    public function parcourirLaChaine(Caisse $caisse): iterable
    {
        return $this->createQueryBuilder('v')
            ->andWhere('v.caisse = :caisse')
            ->setParameter('caisse', $caisse->getId(), UuidType::NAME)
            ->orderBy('v.numero')
            ->getQuery()
            ->toIterable();
    }

    // dernière écriture de la chaîne de la caisse, à lire sous le verrou de la caisse
    public function findDerniereDeLaCaisse(Caisse $caisse): ?Vente
    {
        return $this->createQueryBuilder('v')
            ->andWhere('v.caisse = :caisse')
            ->setParameter('caisse', $caisse->getId(), UuidType::NAME)
            ->orderBy('v.numero', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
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

    // total des ventes et annulations de toutes les sessions de la journée
    public function totalParJournee(Journee $journee): int
    {
        return (int) $this->createQueryBuilder('v')
            ->select('COALESCE(SUM(v.totalTtc), 0)')
            ->join('v.session', 's')
            ->andWhere('s.journee = :journee')
            ->setParameter('journee', $journee->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    // même total, mais calculé depuis les lignes : sert à vérifier la cohérence du journal
    public function totalLignesParJournee(Journee $journee): int
    {
        return (int) $this->createQueryBuilder('v')
            ->select('COALESCE(SUM(l.montantTtc), 0)')
            ->join('v.lignes', 'l')
            ->join('v.session', 's')
            ->andWhere('s.journee = :journee')
            ->setParameter('journee', $journee->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    // une ligne par taux : [taux, ttc, tva], annulations comprises (elles sont négatives)
    public function ventilationParTaux(Journee $journee): array
    {
        return $this->createQueryBuilder('v')
            ->select('l.tauxValeur AS taux, SUM(l.montantTtc) AS ttc, SUM(l.montantTva) AS tva')
            ->join('v.lignes', 'l')
            ->join('v.session', 's')
            ->andWhere('s.journee = :journee')
            ->setParameter('journee', $journee->getId(), UuidType::NAME)
            ->groupBy('l.tauxValeur')
            ->orderBy('l.tauxValeur')
            ->getQuery()
            ->getArrayResult();
    }

    // une ligne par libellé de rayon recopié : [rayon, ttc, tva]
    public function ventilationParRayon(Journee $journee): array
    {
        return $this->createQueryBuilder('v')
            ->select('l.rayonLibelle AS rayon, SUM(l.montantTtc) AS ttc, SUM(l.montantTva) AS tva')
            ->join('v.lignes', 'l')
            ->join('v.session', 's')
            ->andWhere('s.journee = :journee')
            ->setParameter('journee', $journee->getId(), UuidType::NAME)
            ->groupBy('l.rayonLibelle')
            ->orderBy('l.rayonLibelle')
            ->getQuery()
            ->getArrayResult();
    }

    // une ligne par session non clôturée de l'organisation : [session, total, especes]
    public function totauxParSessionNonCloturee(Organisation $organisation): array
    {
        return $this->createQueryBuilder('v')
            ->select('s.id AS session, SUM(v.totalTtc) AS total, SUM(CASE WHEN v.moyenPaiement = :especes THEN v.totalTtc ELSE 0 END) AS especes')
            ->join('v.session', 's')
            ->join('s.caisse', 'c')
            ->join('c.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->andWhere('s.etat != :cloturee')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->setParameter('cloturee', EtatSession::Cloturee)
            ->setParameter('especes', MoyenPaiement::Especes)
            ->groupBy('s.id')
            ->getQuery()
            ->getArrayResult();
    }

    // une ligne par boutique de l'organisation ayant une journée à cette date : [boutique, total]
    public function totauxParBoutiqueEtDate(Organisation $organisation, \DateTimeImmutable $date): array
    {
        return $this->createQueryBuilder('v')
            ->select('b.id AS boutique, SUM(v.totalTtc) AS total')
            ->join('v.session', 's')
            ->join('s.journee', 'j')
            ->join('j.boutique', 'b')
            ->andWhere('b.organisation = :organisation')
            ->andWhere('j.date = :date')
            ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->groupBy('b.id')
            ->getQuery()
            ->getArrayResult();
    }
}
