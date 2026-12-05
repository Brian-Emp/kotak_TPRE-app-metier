<?php

namespace App\Repository;

use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Vente;
use App\Enum\EtatSession;
use App\Enum\MoyenPaiement;
use Doctrine\DBAL\ParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Vente>
 */
class VenteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vente::class);
    }

    // plus grand numéro de la chaîne de la caisse, 0 si elle est vide
    public function dernierNumero(Caisse $caisse): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COALESCE(MAX(numero), 0) FROM vente WHERE caisse_id = ?',
            [$caisse->getId()->toBinary()],
            [ParameterType::BINARY],
        );
    }

    /**
     * Ventes de la caisse dont le numéro est compris entre $du et $au, avec leurs lignes, en deux requêtes
     * et sans entités : valeurs brutes, dans l'ordre attendu par Chainage::condenseDesChampsVente.
     */
    public function findTrancheBrute(Caisse $caisse, int $du, int $au): array
    {
        $connexion = $this->getEntityManager()->getConnection();
        $parametres = [$caisse->getId()->toBinary(), $du, $au];
        $types = [ParameterType::BINARY, ParameterType::INTEGER, ParameterType::INTEGER];

        $lignesParVente = [];
        $lignes = $connexion->fetchAllAssociative(
            'SELECT l.vente_id, l.produit_id, l.libelle, l.rayon_libelle, l.quantite, l.prix_unitaire_ttc, l.taux_valeur, l.montant_ttc, l.montant_tva
             FROM ligne_vente l JOIN vente v ON v.id = l.vente_id
             WHERE v.caisse_id = ? AND v.numero BETWEEN ? AND ?',
            $parametres,
            $types,
        );
        foreach ($lignes as $ligne) {
            $lignesParVente[$ligne['vente_id']][] = [
                Uuid::fromBinary($ligne['produit_id'])->toRfc4122(),
                $ligne['libelle'],
                $ligne['rayon_libelle'],
                (int) $ligne['quantite'],
                (int) $ligne['prix_unitaire_ttc'],
                (int) $ligne['taux_valeur'],
                (int) $ligne['montant_ttc'],
                (int) $ligne['montant_tva'],
            ];
        }

        $ventes = [];
        $resultat = $connexion->fetchAllAssociative(
            'SELECT id, numero, condense_precedent, condense, caisse_id, session_id, horodatage, type, mode, moyen_paiement, total_ttc, motif, vente_annulee_id
             FROM vente WHERE caisse_id = ? AND numero BETWEEN ? AND ? ORDER BY numero',
            $parametres,
            $types,
        );
        foreach ($resultat as $vente) {
            $ventes[] = [
                'id' => Uuid::fromBinary($vente['id'])->toRfc4122(),
                'numero' => (int) $vente['numero'],
                'condensePrecedent' => $vente['condense_precedent'],
                'condense' => $vente['condense'],
                'caisse' => Uuid::fromBinary($vente['caisse_id'])->toRfc4122(),
                'session' => Uuid::fromBinary($vente['session_id'])->toRfc4122(),
                'horodatage' => new \DateTimeImmutable($vente['horodatage']),
                'type' => $vente['type'],
                'mode' => $vente['mode'],
                'moyenPaiement' => $vente['moyen_paiement'],
                'totalTtc' => (int) $vente['total_ttc'],
                'motif' => $vente['motif'],
                'venteAnnulee' => $vente['vente_annulee_id'] === null ? null : Uuid::fromBinary($vente['vente_annulee_id'])->toRfc4122(),
                'lignes' => $lignesParVente[$vente['id']] ?? [],
            ];
        }

        return $ventes;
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
