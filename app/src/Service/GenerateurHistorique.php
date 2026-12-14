<?php

namespace App\Service;

use App\Entity\Journee;
use App\Entity\Utilisateur;
use App\Enum\ModeConsommation;
use App\Repository\BoutiqueRepository;
use App\Repository\CaisseRepository;
use App\Repository\OrganisationRepository;
use App\Repository\ProduitRepository;
use App\Repository\RegleTauxRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\Uid\Uuid;

// T-13 : produit un historique de démonstration, une transaction par jour, par insertions groupées (DBAL)
// les montants, les taux, la TVA et le chaînage suivent exactement les règles de l'application ;
// la clôture de chaque journée passe par le service ClotureJournee lui-même
class GenerateurHistorique
{
    // ventes moyennes par caisse et par jour ouvré, jours de fermeture (1 = lundi, 7 = dimanche)
    private const PROFILS = [
        'BERTHIER' => ['ventes' => 150, 'fermeture' => [1], 'quantiteMax' => 3],
        'MARTIN' => ['ventes' => 40, 'fermeture' => [1, 7], 'quantiteMax' => 2],
    ];

    private const FOND = 15000;
    private const TAILLE_LOT = 500;

    private const MOTIFS_ANNULATION = ['Erreur de saisie', 'Client a changé d\'avis', 'Produit indisponible', 'Mauvais moyen de paiement'];
    private const MOTIFS_APPOINT = ['Monnaie de la banque', 'Rouleaux de pièces'];
    private const MOTIFS_PRELEVEMENT = ['Dépôt à la banque', 'Mise au coffre'];
    private const MOTIFS_JUSTIFICATION = [
        'Erreur de rendu de monnaie sur une vente en espèces',
        'Billet mal compté lors du comptage',
        'Paiement en espèces saisi en carte par erreur',
        'Pièces retrouvées sous le tiroir le lendemain',
    ];

    private Randomizer $hasard;
    private array $boutiques = [];

    // pour chaque caisse et chaque chaîne : [dernier numéro, dernier condensé]
    private array $chaines = [];

    public function __construct(
        private Connection $connexion,
        private EntityManagerInterface $entityManager,
        private OrganisationRepository $organisationRepository,
        private BoutiqueRepository $boutiqueRepository,
        private CaisseRepository $caisseRepository,
        private ProduitRepository $produitRepository,
        private UtilisateurRepository $utilisateurRepository,
        private RegleTauxRepository $regleTauxRepository,
        private CalculTva $calculTva,
        private Chainage $chainage,
        private ClotureJournee $clotureJournee,
    ) {
    }

    // nombre de ventes et de mouvements déjà présents : la génération suppose un journal vide
    public function ecrituresExistantes(): int
    {
        return (int) $this->connexion->fetchOne('SELECT (SELECT COUNT(*) FROM vente) + (SELECT COUNT(*) FROM mouvement_caisse)');
    }

    public function journeesAvant(\DateTimeImmutable $jour): int
    {
        return (int) $this->connexion->fetchOne('SELECT COUNT(*) FROM journee WHERE date < ?', [$jour->format('Y-m-d')]);
    }

    // après l'insertion massive, MySQL recalcule ses statistiques pour choisir de bons plans d'exécution
    public function analyserTables(): void
    {
        $resultat = $this->connexion->fetchAllAssociative('ANALYZE TABLE vente, ligne_vente, mouvement_caisse, session_caisse, journee, ventilation_journee, ancrage_cloture');
        foreach ($resultat as $ligne) {
            if ($ligne['Msg_type'] === 'error') {
                throw new \RuntimeException('ANALYZE TABLE a échoué pour ' . $ligne['Table'] . ' : ' . $ligne['Msg_text']);
            }
        }
    }

    // lit une fois pour toutes les boutiques, caisses, personnels, produits et taux, sous forme de tableaux simples
    public function preparer(int $graine): void
    {
        $this->hasard = new Randomizer(new Mt19937($graine));
        $this->boutiques = [];
        $this->chaines = [];

        foreach ($this->organisationRepository->findToutesParRaisonSociale() as $organisation) {
            $profil = self::PROFILS[$organisation->getIdentifiantClient()] ?? null;
            if ($profil === null) {
                continue;
            }

            $gerante = null;
            $personnelParBoutique = [];
            foreach ($this->utilisateurRepository->findByOrganisation($organisation) as $utilisateur) {
                if (!$utilisateur->isActif()) {
                    continue;
                }
                $roles = $utilisateur->getRoles();
                if (in_array('ROLE_GERANTE', $roles, true)) {
                    $gerante ??= (string) $utilisateur->getId();
                } elseif ($utilisateur->getBoutique() !== null && (in_array('ROLE_RESPONSABLE', $roles, true) || in_array('ROLE_CAISSIER', $roles, true))) {
                    $personnelParBoutique[(string) $utilisateur->getBoutique()->getId()][] = [
                        'id' => (string) $utilisateur->getId(),
                        'responsable' => in_array('ROLE_RESPONSABLE', $roles, true),
                    ];
                }
            }

            foreach ($this->boutiqueRepository->findByOrganisation($organisation) as $boutique) {
                $id = (string) $boutique->getId();
                $personnel = $personnelParBoutique[$id] ?? [];

                $responsable = null;
                foreach ($personnel as $membre) {
                    if ($membre['responsable']) {
                        $responsable = $membre['id'];
                    }
                }

                // sans personnel en boutique, c'est la gérante qui tient la caisse (Boucherie Martin)
                if (count($personnel) === 0 && $gerante !== null) {
                    $personnel[] = ['id' => $gerante, 'responsable' => true];
                }

                $caisses = [];
                foreach ($this->caisseRepository->findPourOuverture($organisation, $boutique, false) as $caisse) {
                    $caisses[] = (string) $caisse->getId();
                    $this->chaines[(string) $caisse->getId()] = [
                        'ventes' => [0, Chainage::CONDENSE_INITIAL],
                        'mouvements' => [0, Chainage::CONDENSE_INITIAL],
                    ];
                }

                $produits = [];
                foreach ($this->produitRepository->findActifsParBoutique($boutique) as $produit) {
                    $taux = [];
                    foreach (ModeConsommation::cases() as $mode) {
                        $regle = $this->regleTauxRepository->findPourCategorieEtMode($produit->getCategorieFiscale(), $mode);
                        if ($regle === null) {
                            continue 2;
                        }
                        $taux[$mode->value] = $regle->getTaux()->getValeur();
                    }
                    $produits[] = [
                        'id' => (string) $produit->getId(),
                        'libelle' => $produit->getLibelle(),
                        'prix' => $produit->getPrixTtc(),
                        'rayon' => (string) $produit->getRayon()->getId(),
                        'rayonLibelle' => $produit->getRayon()->getLibelle(),
                        'taux' => $taux,
                    ];
                }

                if (count($caisses) === 0 || count($produits) === 0 || count($personnel) === 0) {
                    continue;
                }

                $this->boutiques[] = [
                    'id' => $id,
                    'profil' => $profil,
                    'caisses' => $caisses,
                    'personnel' => $personnel,
                    'responsable' => $responsable,
                    'gerante' => $gerante,
                    'produits' => $produits,
                ];
            }
        }

        $this->entityManager->clear();
    }

    /**
     * Génère et clôture toutes les journées d'un jour, dans une seule transaction.
     *
     * @return array{journees: int, ventes: int, lignes: int, mouvements: int}
     */
    public function genererJour(\DateTimeImmutable $jour): array
    {
        $compteurs = ['journees' => 0, 'ventes' => 0, 'lignes' => 0, 'mouvements' => 0];

        $this->connexion->beginTransaction();
        try {
            foreach ($this->boutiques as $boutique) {
                if (in_array((int) $jour->format('N'), $boutique['profil']['fermeture'], true)) {
                    continue;
                }
                foreach ($this->genererBoutique($boutique, $jour) as $cle => $nombre) {
                    $compteurs[$cle] += $nombre;
                }
                $compteurs['journees']++;
            }
            $this->connexion->commit();
        } catch (\Throwable $e) {
            $this->connexion->rollBack();
            throw $e;
        }

        $this->entityManager->clear();

        return $compteurs;
    }

    private function genererBoutique(array $boutique, \DateTimeImmutable $jour): array
    {
        $journee = $this->uuid($jour->setTime(6, 0));
        $this->inserer('journee', ['id', 'date', 'etat', 'boutique_id'], [[$journee, $jour->format('Y-m-d'), 'ouverte', $boutique['id']]]);

        $sessions = [];
        $ventes = [];
        $lignes = [];
        $mouvements = [];
        $comptages = [];

        $personnel = $this->hasard->shuffleArray($boutique['personnel']);
        foreach ($boutique['caisses'] as $rang => $caisse) {
            $titulaire = $personnel[$rang % count($personnel)];
            $ouverture = $jour->setTime(6, 30)->modify('+' . $this->hasard->getInt(0, 1200) . ' seconds');
            $session = $this->uuid($ouverture);

            $especes = $this->genererVentes($boutique, $jour, $caisse, $session, $ventes, $lignes);
            $soldeMouvements = $this->genererMouvements($jour, $caisse, $session, $especes, $mouvements);

            $comptage = $this->genererComptage($boutique, $jour, $session, $titulaire, self::FOND + $especes[24 * 3600] + $soldeMouvements);
            $comptages[] = $comptage;

            // une session justifiée est clôturée au moment de la justification, comme dans l'application
            $clotureeLe = $comptage[6] ?? $this->texte($jour->setTime(19, 10, $this->hasard->getInt(0, 59)));
            $sessions[] = [$session, $this->texte($ouverture), self::FOND, 'cloturee', $clotureeLe, $caisse, $titulaire['id'], $journee];
        }

        $this->inserer('session_caisse', ['id', 'ouverte_le', 'fond_initial', 'etat', 'cloturee_le', 'caisse_id', 'utilisateur_id', 'journee_id'], $sessions);
        $this->inserer('vente', ['id', 'horodatage', 'type', 'mode', 'moyen_paiement', 'total_ttc', 'motif', 'session_id', 'vente_annulee_id', 'numero', 'condense_precedent', 'condense', 'caisse_id'], $ventes);
        $this->inserer('ligne_vente', ['id', 'libelle', 'rayon_libelle', 'quantite', 'prix_unitaire_ttc', 'taux_valeur', 'montant_ttc', 'montant_tva', 'vente_id', 'produit_id', 'rayon_id'], $lignes);
        $this->inserer('mouvement_caisse', ['id', 'horodatage', 'type', 'montant', 'motif', 'session_id', 'numero', 'condense_precedent', 'condense', 'caisse_id'], $mouvements);
        $this->inserer('comptage', ['id', 'theorique', 'compte', 'ecart', 'declare_le', 'motif', 'justifie_le', 'session_id', 'declare_par_id', 'justifie_par_id'], $comptages);

        // clôture par le service de l'application : ventilations, ancrages et total, exactement comme à l'écran
        $auteur = $boutique['responsable'] ?? $boutique['gerante'];
        $this->clotureJournee->cloturer(
            $this->entityManager->find(Journee::class, Uuid::fromString($journee)),
            $this->entityManager->getReference(Utilisateur::class, Uuid::fromString($auteur)),
        );
        $this->connexion->executeStatement(
            'UPDATE journee SET cloturee_le = ? WHERE id = UNHEX(?)',
            [$this->texte($jour->setTime(19, 30)->modify('+' . $this->hasard->getInt(0, 900) . ' seconds')), $this->hex($journee)],
        );

        return ['ventes' => count($ventes), 'lignes' => count($lignes), 'mouvements' => count($mouvements)];
    }

    /**
     * Ventes de la session, chaînées à la suite de la caisse.
     *
     * @return array espèces encaissées cumulées, indexées par seconde de la journée (clé 86400 : total du jour)
     */
    private function genererVentes(array $boutique, \DateTimeImmutable $jour, string $caisse, string $session, array &$ventes, array &$lignes): array
    {
        // plus de monde le week-end, moins en semaine, et une variation de plus ou moins 15 %
        $facteur = (int) $jour->format('N') >= 6 ? 130 : 85;
        $nombre = max(1, intdiv($boutique['profil']['ventes'] * $facteur * $this->hasard->getInt(85, 115), 10000));

        $secondes = [];
        for ($i = 0; $i < $nombre; $i++) {
            // dernière vente à 18h55 : une annulation, jusqu'à deux minutes après, reste avant le comptage de 19h00
            $secondes[] = 7 * 3600 + $this->hasard->getInt(0, 11 * 3600 + 55 * 60);
        }
        sort($secondes);

        $especes = [];
        $cumul = 0;
        $derniere = 0;
        foreach ($secondes as $seconde) {
            $seconde = max($seconde, $derniere + 1);
            $vente = $this->genererVente($boutique, $jour, $caisse, $session, $seconde, $ventes, $lignes);
            $derniere = $seconde;
            if ($vente['moyen'] === 'especes') {
                $cumul += $vente['total'];
            }

            // environ une vente sur cinquante est annulée peu après
            if ($this->hasard->getInt(1, 50) === 1) {
                $seconde += $this->hasard->getInt(20, 120);
                $this->genererAnnulation($jour, $caisse, $session, $seconde, $vente, $ventes, $lignes);
                $derniere = $seconde;
                if ($vente['moyen'] === 'especes') {
                    $cumul -= $vente['total'];
                }
            }
            $especes[$derniere] = $cumul;
        }
        $especes[24 * 3600] = $cumul;

        return $especes;
    }

    private function genererVente(array $boutique, \DateTimeImmutable $jour, string $caisse, string $session, int $seconde, array &$ventes, array &$lignes): array
    {
        $mode = $this->hasard->getInt(1, 100) <= 70 ? ModeConsommation::AEmporter->value : ModeConsommation::SurPlace->value;
        $tirage = $this->hasard->getInt(1, 100);
        $moyen = $tirage <= 60 ? 'especes' : ($tirage <= 95 ? 'carte' : 'titre_restaurant');

        $produits = $boutique['produits'];
        $nombreLignes = $this->hasard->getInt(1, min(4, count($produits)));
        $choisis = $this->hasard->pickArrayKeys($produits, $nombreLignes);

        $horodatage = $jour->setTime(0, 0)->modify('+' . $seconde . ' seconds');
        $id = $this->uuid($horodatage);

        $details = [];
        $total = 0;
        foreach ($choisis as $cle) {
            $produit = $produits[$cle];
            $quantite = $this->hasard->getInt(1, $boutique['profil']['quantiteMax']);
            $taux = $produit['taux'][$mode];
            $ttc = $produit['prix'] * $quantite;
            $details[] = [$produit, $quantite, $taux, $ttc, $this->calculTva->montantTva($ttc, $taux)];
            $total += $ttc;
        }

        $this->ajouterVente($caisse, $session, $id, $horodatage, 'vente', $mode, $moyen, $total, null, null, $details, $ventes, $lignes);

        return ['id' => $id, 'mode' => $mode, 'moyen' => $moyen, 'total' => $total, 'details' => $details];
    }

    // même construction que AnnulationVente : lignes et total recopiés en négatif
    private function genererAnnulation(\DateTimeImmutable $jour, string $caisse, string $session, int $seconde, array $vente, array &$ventes, array &$lignes): void
    {
        $horodatage = $jour->setTime(0, 0)->modify('+' . $seconde . ' seconds');

        $details = [];
        foreach ($vente['details'] as [$produit, $quantite, $taux, $ttc, $tva]) {
            $details[] = [$produit, -$quantite, $taux, -$ttc, -$tva];
        }

        $motif = self::MOTIFS_ANNULATION[$this->hasard->getInt(0, count(self::MOTIFS_ANNULATION) - 1)];
        $this->ajouterVente($caisse, $session, $this->uuid($horodatage), $horodatage, 'annulation', $vente['mode'], $vente['moyen'], -$vente['total'], $motif, $vente['id'], $details, $ventes, $lignes);
    }

    private function ajouterVente(string $caisse, string $session, string $id, \DateTimeImmutable $horodatage, string $type, string $mode, string $moyen, int $total, ?string $motif, ?string $venteAnnulee, array $details, array &$ventes, array &$lignes): void
    {
        [$numero, $precedent] = $this->chaines[$caisse]['ventes'];
        $numero++;

        $pourCondense = [];
        foreach ($details as [$produit, $quantite, $taux, $ttc, $tva]) {
            $pourCondense[] = [$produit['id'], $produit['libelle'], $produit['rayonLibelle'], $quantite, $produit['prix'], $taux, $ttc, $tva];
            $lignes[] = [$this->uuid($horodatage), $produit['libelle'], $produit['rayonLibelle'], $quantite, $produit['prix'], $taux, $ttc, $tva, $id, $produit['id'], $produit['rayon']];
        }

        $condense = $this->chainage->condenseDesChampsVente($precedent, $numero, $caisse, $session, $horodatage, $type, $mode, $moyen, $total, $motif, $venteAnnulee, $pourCondense);
        $ventes[] = [$id, $this->texte($horodatage), $type, $mode, $moyen, $total, $motif, $session, $venteAnnulee, $numero, $precedent, $condense, $caisse];

        $this->chaines[$caisse]['ventes'] = [$numero, $condense];
    }

    /**
     * Un appoint le matin une fois sur deux, un prélèvement l'après-midi si le tiroir le permet, au moins un mouvement.
     *
     * @return int solde des mouvements (appoints moins prélèvements)
     */
    private function genererMouvements(\DateTimeImmutable $jour, string $caisse, string $session, array $especes, array &$mouvements): int
    {
        $solde = 0;
        $avecAppoint = $this->hasard->getInt(0, 1) === 1;

        $secondePrelevement = $this->hasard->getInt(14 * 3600, 17 * 3600);
        $especesAvant = 0;
        foreach ($especes as $seconde => $cumul) {
            if ($seconde > $secondePrelevement) {
                break;
            }
            $especesAvant = $cumul;
        }

        $appoint = $this->hasard->getInt(2, 5) * 1000;
        $disponible = self::FOND + ($avecAppoint ? $appoint : 0) + $especesAvant;
        $prelevement = min($this->hasard->getInt(10, 30) * 1000, intdiv(max(0, $disponible - 10000), 1000) * 1000);

        if ($avecAppoint || $prelevement === 0) {
            $this->ajouterMouvement($jour, $caisse, $session, $this->hasard->getInt(9 * 3600, 11 * 3600), 'appoint', $appoint, self::MOTIFS_APPOINT, $mouvements);
            $solde += $appoint;
        }
        if ($prelevement > 0) {
            $this->ajouterMouvement($jour, $caisse, $session, $secondePrelevement, 'prelevement', $prelevement, self::MOTIFS_PRELEVEMENT, $mouvements);
            $solde -= $prelevement;
        }

        return $solde;
    }

    private function ajouterMouvement(\DateTimeImmutable $jour, string $caisse, string $session, int $seconde, string $type, int $montant, array $motifs, array &$mouvements): void
    {
        [$numero, $precedent] = $this->chaines[$caisse]['mouvements'];
        $numero++;

        $horodatage = $jour->setTime(0, 0)->modify('+' . $seconde . ' seconds');
        $motif = $motifs[$this->hasard->getInt(0, count($motifs) - 1)];
        $condense = $this->chainage->condenseDesChampsMouvement($precedent, $numero, $caisse, $session, $horodatage, $type, $montant, $motif);

        $mouvements[] = [$this->uuid($horodatage), $this->texte($horodatage), $type, $montant, $motif, $session, $numero, $precedent, $condense, $caisse];
        $this->chaines[$caisse]['mouvements'] = [$numero, $condense];
    }

    // 94 % sans écart, 5 % sous le seuil, 1 % au-dessus, justifié par un encadrant autre que le titulaire (RM-07)
    private function genererComptage(array $boutique, \DateTimeImmutable $jour, string $session, array $titulaire, int $theorique): array
    {
        $justifiePar = null;
        if (!$titulaire['responsable'] && $boutique['responsable'] !== null) {
            $justifiePar = $boutique['responsable'];
        } elseif ($boutique['gerante'] !== null && $boutique['gerante'] !== $titulaire['id']) {
            $justifiePar = $boutique['gerante'];
        }

        $tirage = $this->hasard->getInt(1, 100);
        $signe = $this->hasard->getInt(0, 1) === 1 ? 1 : -1;
        $ecart = 0;
        if ($tirage === 100 && $justifiePar !== null) {
            $ecart = $signe * $this->hasard->getInt(600, 3000);
        } elseif ($tirage >= 95) {
            $ecart = $signe * $this->hasard->getInt(1, 450);
        }
        $compte = max(0, $theorique - $ecart);
        $ecart = $theorique - $compte;

        $motif = null;
        $justifieLe = null;
        if (abs($ecart) > 500) {
            $motif = self::MOTIFS_JUSTIFICATION[$this->hasard->getInt(0, count(self::MOTIFS_JUSTIFICATION) - 1)];
            $justifieLe = $this->texte($jour->setTime(19, 8, $this->hasard->getInt(0, 59)));
        } else {
            $justifiePar = null;
        }

        $declareLe = $jour->setTime(19, 0)->modify('+' . $this->hasard->getInt(0, 300) . ' seconds');

        return [$this->uuid($declareLe), $theorique, $compte, $ecart, $this->texte($declareLe), $motif, $justifieLe, $session, $titulaire['id'], $justifiePar];
    }

    // insertion groupée par lots ; les identifiants (UUID) passent en hexadécimal et sont convertis par UNHEX
    private function inserer(string $table, array $colonnes, array $lignes): void
    {
        $marques = [];
        foreach ($colonnes as $colonne) {
            $marques[] = ($colonne === 'id' || str_ends_with($colonne, '_id')) ? 'UNHEX(?)' : '?';
        }
        $modele = '(' . implode(', ', $marques) . ')';

        foreach (array_chunk($lignes, self::TAILLE_LOT) as $lot) {
            $valeurs = [];
            foreach ($lot as $ligne) {
                foreach ($colonnes as $rang => $colonne) {
                    $valeur = $ligne[$rang];
                    $valeurs[] = ($marques[$rang] === 'UNHEX(?)' && $valeur !== null) ? $this->hex($valeur) : $valeur;
                }
            }

            $this->connexion->executeStatement(
                sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', $colonnes), implode(', ', array_fill(0, count($lot), $modele))),
                $valeurs,
            );
        }
    }

    // UUID version 7 tiré du générateur pseudo-aléatoire : même graine, mêmes identifiants
    private function uuid(\DateTimeImmutable $moment): string
    {
        $millisecondes = $moment->getTimestamp() * 1000 + $this->hasard->getInt(0, 999);
        $hex = str_pad(dechex($millisecondes), 12, '0', STR_PAD_LEFT) . bin2hex($this->hasard->getBytes(10));
        $hex[12] = '7';
        $hex[16] = dechex(8 | (hexdec($hex[16]) & 3));

        return (string) Uuid::fromString(substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20));
    }

    private function hex(string $uuid): string
    {
        return str_replace('-', '', $uuid);
    }

    // précision de MySQL : la seconde
    private function texte(\DateTimeImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s');
    }
}
