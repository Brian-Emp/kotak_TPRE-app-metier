<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

// caisse externe simulée : envoie des ventes aléatoires à l'API, comme le ferait une vraie caisse
#[AsCommand(name: 'app:simuler-caisse', description: 'Simule une caisse externe qui envoie des ventes à l\'API')]
class SimulerCaisseCommand
{
    private const MOTIFS_ANNULATION = ['Erreur de saisie', 'Client a changé d\'avis', 'Produit indisponible', 'Mauvais moyen de paiement'];

    public function __construct(
        private HttpClientInterface $client,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $adresse,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Jeton d\'API de la caisse')] string $jeton,
        #[Option(description: 'Nombre de ventes à envoyer')] int $ventes = 10,
        #[Option(description: 'Pause entre deux ventes, en millisecondes')] int $pause = 500,
        #[Option(description: 'Accepter le certificat local de Caddy')] bool $dev = false,
    ): int {
        // la commande tourne dans le conteneur php : le nom de domaine est dirigé vers le conteneur caddy
        $hote = parse_url($this->adresse, PHP_URL_HOST);
        $ipCaddy = gethostbyname('caddy');
        if ($ipCaddy === 'caddy') {
            $io->error('Conteneur caddy introuvable : lancez la commande dans le conteneur php.');

            return Command::FAILURE;
        }

        $client = $this->client->withOptions([
            'base_uri' => $this->adresse,
            'headers' => ['Authorization' => 'Bearer ' . $jeton],
            'resolve' => [$hote => $ipCaddy],
            'verify_peer' => !$dev,
            'verify_host' => !$dev,
        ]);

        try {
            $reponse = $client->request('GET', '/api/produits');
            $produits = $this->lire($reponse);
            if ($reponse->getStatusCode() !== 200) {
                return $this->erreurApi($io, 'Catalogue', $reponse->getStatusCode(), $produits);
            }
            if (count($produits) === 0) {
                $io->error('Le catalogue de la boutique est vide.');

                return Command::FAILURE;
            }
            $io->writeln(count($produits) . ' produits au catalogue. Envoi de ' . $ventes . ' ventes.');

            $nombreAnnulations = 0;
            $net = 0;
            $especes = 0;

            for ($i = 1; $i <= $ventes; $i++) {
                $reponse = $client->request('POST', '/api/ventes', ['json' => $this->venteAleatoire($produits)]);
                $vente = $this->lire($reponse);
                if ($reponse->getStatusCode() !== 201) {
                    return $this->erreurApi($io, 'Vente', $reponse->getStatusCode(), $vente);
                }
                $this->afficher($io, 'Vente', $vente['totalTtc'], $reponse->getStatusCode(), $vente['moyenPaiement']);
                $net += $vente['totalTtc'];
                if ($vente['moyenPaiement'] === 'especes') {
                    $especes += $vente['totalTtc'];
                }

                // environ une vente sur quinze est annulée juste après
                if (random_int(1, 15) === 1) {
                    $motif = self::MOTIFS_ANNULATION[array_rand(self::MOTIFS_ANNULATION)];
                    $reponse = $client->request('POST', '/api/ventes/' . $vente['id'] . '/annulation', ['json' => ['motif' => $motif]]);
                    $annulation = $this->lire($reponse);
                    if ($reponse->getStatusCode() !== 201) {
                        return $this->erreurApi($io, 'Annulation', $reponse->getStatusCode(), $annulation);
                    }
                    $this->afficher($io, 'Annulation', $annulation['totalTtc'], $reponse->getStatusCode(), $motif);
                    $nombreAnnulations++;
                    $net += $annulation['totalTtc'];
                    if ($annulation['moyenPaiement'] === 'especes') {
                        $especes += $annulation['totalTtc'];
                    }
                }

                if ($i < $ventes) {
                    usleep($pause * 1000);
                }
            }
        } catch (ExceptionInterface $e) {
            $io->error('API injoignable : ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->definitionList(
            ['Ventes envoyées' => (string) $ventes],
            ['Annulations' => (string) $nombreAnnulations],
            ['Net encaissé' => $this->euros($net)],
            ['Dont espèces' => $this->euros($especes)],
        );
        $io->success('Simulation terminée.');

        return Command::SUCCESS;
    }

    // 1 à 4 produits différents, quantités 1 à 3, 70 % à emporter, 60 % espèces, 35 % carte, 5 % titre-restaurant
    private function venteAleatoire(array $produits): array
    {
        $nombreLignes = random_int(1, min(4, count($produits)));
        $lignes = [];
        foreach ((array) array_rand($produits, $nombreLignes) as $indice) {
            $lignes[] = ['produit' => $produits[$indice]['id'], 'quantite' => random_int(1, 3)];
        }

        $tirage = random_int(1, 100);
        if ($tirage <= 60) {
            $paiement = 'especes';
        } elseif ($tirage <= 95) {
            $paiement = 'carte';
        } else {
            $paiement = 'titre_restaurant';
        }

        return [
            'mode' => random_int(1, 100) <= 70 ? 'a_emporter' : 'sur_place',
            'moyenPaiement' => $paiement,
            'lignes' => $lignes,
        ];
    }

    private function lire(ResponseInterface $reponse): array
    {
        try {
            return $reponse->toArray(false);
        } catch (ExceptionInterface) {
            return [];
        }
    }

    private function afficher(SymfonyStyle $io, string $type, int $total, int $code, string $detail): void
    {
        $io->writeln(sprintf('%s  %-10s  %12s  %d  %s', date('H:i:s'), $type, $this->euros($total), $code, $detail));
    }

    private function erreurApi(SymfonyStyle $io, string $operation, int $code, array $donnees): int
    {
        $io->error(sprintf('%s refusée par l\'API (code %d) : %s', $operation, $code, $donnees['erreur'] ?? 'réponse inattendue'));

        return Command::FAILURE;
    }

    // affichage d'un montant en centimes, sans passer par un nombre à virgule
    private function euros(int $centimes): string
    {
        $signe = $centimes < 0 ? '-' : '';
        $centimes = abs($centimes);

        return sprintf('%s%d,%02d €', $signe, intdiv($centimes, 100), $centimes % 100);
    }
}
