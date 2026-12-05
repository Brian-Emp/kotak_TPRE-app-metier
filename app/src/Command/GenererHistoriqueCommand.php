<?php

namespace App\Command;

use App\Service\GenerateurHistorique;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

// T-13 : historique de démonstration, du jour J-N à la veille ; aujourd'hui reste libre pour la démonstration en direct
#[AsCommand(name: 'app:generer-historique', description: 'Génère un historique de ventes, comptages et clôtures pour la démonstration')]
class GenererHistoriqueCommand
{
    public function __construct(
        private GenerateurHistorique $generateur,
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Nombre de jours d\'historique, jusqu\'à la veille')] int $jours = 365,
        #[Option(description: 'Graine du hasard : la même graine redonne le même jeu')] ?int $graine = null,
    ): int {
        // en mode debug, Doctrine garde et écrit chaque requête : des centaines de milliers ici
        if ($this->debug) {
            $io->error('Lancez la commande avec --no-debug : en mode debug, chaque requête serait gardée en mémoire et écrite dans le journal.');

            return Command::FAILURE;
        }

        if ($jours < 1 || $jours > 730) {
            $io->error('Le nombre de jours doit être compris entre 1 et 730.');

            return Command::FAILURE;
        }

        $aujourdhui = new \DateTimeImmutable('today');
        if ($this->generateur->ecrituresExistantes() > 0 || $this->generateur->journeesAvant($aujourdhui) > 0) {
            $io->error('Le journal contient déjà des écritures ou des journées : lancez d\'abord scripts/reinitialiser-demo.sh.');

            return Command::FAILURE;
        }

        $graine ??= random_int(1, 999999);
        $io->writeln(sprintf('Génération de %d jours d\'historique (graine %d).', $jours, $graine));

        $debut = microtime(true);
        $this->generateur->preparer($graine);

        $totaux = ['journees' => 0, 'ventes' => 0, 'lignes' => 0, 'mouvements' => 0];
        $io->progressStart($jours);
        for ($i = $jours; $i >= 1; $i--) {
            foreach ($this->generateur->genererJour($aujourdhui->modify('-' . $i . ' days')) as $cle => $nombre) {
                $totaux[$cle] += $nombre;
            }
            $io->progressAdvance();
        }
        $io->progressFinish();

        $io->writeln('Mise à jour des statistiques des tables (ANALYZE TABLE).');
        $this->generateur->analyserTables();

        $io->definitionList(
            ['Journées clôturées' => (string) $totaux['journees']],
            ['Ventes et annulations' => (string) $totaux['ventes']],
            ['Lignes de vente' => (string) $totaux['lignes']],
            ['Mouvements' => (string) $totaux['mouvements']],
            ['Durée' => sprintf('%d s', (int) round(microtime(true) - $debut))],
        );
        $io->success('Historique généré. Contrôle conseillé : bin/console app:verifier-chaine');

        return Command::SUCCESS;
    }
}
