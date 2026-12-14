<?php

namespace App\Repository;

use App\Entity\Caisse;
use App\Entity\MouvementCaisse;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Enum\EtatSession;
use App\Enum\TypeMouvement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<MouvementCaisse>
 */
class MouvementCaisseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MouvementCaisse::class);
    }

    // plus grand numéro de la chaîne de la caisse, 0 si elle est vide
    public function dernierNumero(Caisse $caisse): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COALESCE(MAX(numero), 0) FROM mouvement_caisse WHERE caisse_id = ?',
            [$caisse->getId()->toBinary()],
            [ParameterType::BINARY],
        );
    }

    // mouvements de la caisse dont le numéro est compris entre $du et $au, en une requête et sans entités
    public function findTrancheBrute(Caisse $caisse, int $du, int $au): array
    {
        $resultat = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT id, numero, condense_precedent, condense, caisse_id, session_id, horodatage, type, montant, motif
             FROM mouvement_caisse WHERE caisse_id = ? AND numero BETWEEN ? AND ? ORDER BY numero',
            [$caisse->getId()->toBinary(), $du, $au],
            [ParameterType::BINARY, ParameterType::INTEGER, ParameterType::INTEGER],
        );

        $mouvements = [];
        foreach ($resultat as $mouvement) {
            $mouvements[] = [
                'id' => Uuid::fromBinary($mouvement['id'])->toRfc4122(),
                'numero' => (int) $mouvement['numero'],
                'condensePrecedent' => $mouvement['condense_precedent'],
                'condense' => $mouvement['condense'],
                'caisse' => Uuid::fromBinary($mouvement['caisse_id'])->toRfc4122(),
                'session' => Uuid::fromBinary($mouvement['session_id'])->toRfc4122(),
                'horodatage' => new \DateTimeImmutable($mouvement['horodatage']),
                'type' => $mouvement['type'],
                'montant' => (int) $mouvement['montant'],
                'motif' => $mouvement['motif'],
            ];
        }

        return $mouvements;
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
