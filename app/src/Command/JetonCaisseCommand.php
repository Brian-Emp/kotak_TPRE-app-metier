<?php

namespace App\Command;

use App\Repository\CaisseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

#[AsCommand(name: 'app:jeton-caisse', description: 'Génère un nouveau jeton d\'API pour une caisse')]
class JetonCaisseCommand
{
    public function __construct(
        private CaisseRepository $caisseRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument(description: 'Identifiant (UUID) de la caisse')] string $id): int
    {
        $caisse = Uuid::isValid($id) ? $this->caisseRepository->find(Uuid::fromString($id)) : null;
        if ($caisse === null) {
            $io->error('Caisse introuvable.');

            return Command::FAILURE;
        }

        // 32 octets aléatoires = 64 caractères hexadécimaux ; seule l'empreinte est enregistrée
        $jeton = bin2hex(random_bytes(32));
        $caisse->setJetonApiHash(hash('sha256', $jeton));
        $this->entityManager->flush();

        $io->success('Nouveau jeton pour ' . $caisse->getLibelle() . ' (' . $caisse->getBoutique()->getNom() . '). Il ne sera plus jamais affiché, l\'ancien ne fonctionne plus.');
        $io->writeln($jeton);

        return Command::SUCCESS;
    }
}
