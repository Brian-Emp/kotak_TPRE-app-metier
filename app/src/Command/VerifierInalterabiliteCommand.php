<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

// T-05 : avec le compte de l'application, la base doit refuser toute modification du journal
#[AsCommand(name: 'app:verifier-inalterabilite', description: 'Vérifie que la base refuse la modification et la suppression d\'une vente')]
class VerifierInalterabiliteCommand
{
    // erreur MySQL « commande refusée à l'utilisateur sur la table »
    private const REFUS_DE_DROIT = 1142;

    public function __construct(
        private Connection $connexion,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $id = $this->connexion->fetchOne('SELECT id FROM vente LIMIT 1');
        if ($id === false) {
            $io->error('Aucune vente en base : lancez d\'abord le simulateur de caisse.');

            return Command::FAILURE;
        }

        $venteId = Uuid::fromBinary($id)->toRfc4122();
        $io->writeln('Compte MySQL utilisé : ' . $this->connexion->fetchOne('SELECT CURRENT_USER()'));
        $io->writeln('Vente visée : ' . $venteId);

        $tentatives = [
            'UPDATE' => 'UPDATE vente SET total_ttc = total_ttc + 1 WHERE id = ?',
            'DELETE' => 'DELETE FROM vente WHERE id = ?',
        ];

        $echec = false;
        foreach ($tentatives as $operation => $sql) {
            // tentative dans une transaction annulée : même acceptée, elle ne laisserait aucune trace
            $this->connexion->beginTransaction();
            try {
                $this->connexion->executeStatement($sql, [$id], [ParameterType::BINARY]);
                $io->writeln('<error>' . $operation . ' accepté par la base : le journal peut être modifié.</error>');
                $echec = true;
            } catch (DriverException $e) {
                if ($e->getCode() === self::REFUS_DE_DROIT) {
                    $io->writeln('<info>' . $operation . ' refusé par la base (erreur MySQL ' . $e->getCode() . ').</info>');
                    $this->logger->warning('Modification du journal refusée par la base', [
                        'operation' => $operation,
                        'table' => 'vente',
                        'vente' => $venteId,
                        'erreur_mysql' => $e->getCode(),
                    ]);
                } else {
                    $io->writeln('<error>' . $operation . ' refusé, mais pas par les droits (erreur MySQL ' . $e->getCode() . ').</error>');
                    $echec = true;
                }
            } finally {
                $this->connexion->rollBack();
            }
        }

        if ($echec) {
            $io->error('Le journal n\'est pas protégé par la base.');

            return Command::FAILURE;
        }

        $io->success('Le journal est inaltérable : la base refuse la modification et la suppression.');

        return Command::SUCCESS;
    }
}
