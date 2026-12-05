<?php

namespace App\Command;

use App\Repository\OrganisationRepository;
use App\Service\VerificationChaine;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

// T-14 : contrôle du chaînage du journal, pour une organisation ou pour toutes
#[AsCommand(name: 'app:verifier-chaine', description: 'Contrôle la chaîne des ventes et des mouvements de chaque caisse')]
class VerifierChaineCommand
{
    public function __construct(
        private OrganisationRepository $organisationRepository,
        private VerificationChaine $verificationChaine,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Identifiant client de l\'organisation (toutes si absent)')] ?string $identifiantClient = null,
    ): int {
        if ($identifiantClient === null) {
            $organisations = $this->organisationRepository->findToutesParRaisonSociale();
        } else {
            $organisation = $this->organisationRepository->findOneBy(['identifiantClient' => $identifiantClient]);
            if ($organisation === null) {
                $io->error('Organisation introuvable : ' . $identifiantClient . '.');

                return Command::FAILURE;
            }
            $organisations = [$organisation];
        }

        $intacte = true;
        foreach ($organisations as $organisation) {
            $nom = $organisation->getRaisonSociale() . ' (' . $organisation->getIdentifiantClient() . ')';
            $resultat = $this->verificationChaine->verifier($organisation);

            if (count($resultat['anomalies']) === 0) {
                $io->writeln(sprintf('%s : Chaîne intacte (%d écritures contrôlées)', $nom, $resultat['controlees']));
                continue;
            }

            $intacte = false;
            $io->writeln(sprintf('%s : %d anomalie(s) sur %d écritures contrôlées', $nom, count($resultat['anomalies']), $resultat['controlees']));
            $lignes = [];
            foreach ($resultat['anomalies'] as $anomalie) {
                $lignes[] = [
                    $anomalie['type'],
                    $anomalie['caisse'],
                    $anomalie['chaine'],
                    $anomalie['numero'],
                    $anomalie['id'] ?? '-',
                    $anomalie['horodatage'] ?? '-',
                    $anomalie['detail'],
                ];
                $this->logger->warning('Anomalie dans la chaîne du journal.', ['organisation' => $organisation->getIdentifiantClient()] + $anomalie);
            }
            $io->table(['Anomalie', 'Caisse', 'Chaîne', 'Numéro', 'Écriture', 'Horodatage', 'Détail'], $lignes);
        }

        return $intacte ? Command::SUCCESS : Command::FAILURE;
    }
}
