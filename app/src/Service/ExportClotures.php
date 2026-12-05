<?php

namespace App\Service;

use App\Entity\Boutique;
use App\Entity\Organisation;
use App\Entity\VentilationJournee;
use App\Exception\RegleMetierException;
use App\Repository\VentilationJourneeRepository;

// F-11 : export des clôtures au format CSV lisible par Excel en français
class ExportClotures
{
    public function __construct(private VentilationJourneeRepository $ventilationJourneeRepository)
    {
    }

    // contrôle la période saisie (AAAA-MM-JJ) et la renvoie sous forme de deux dates
    public function periode(string $du, string $au): array
    {
        $debut = $this->lireDate($du);
        $fin = $this->lireDate($au);

        if ($debut === null || $fin === null) {
            throw new RegleMetierException('Saisissez deux dates valides pour la période.');
        }
        if ($debut > $fin) {
            throw new RegleMetierException('La date de début doit précéder la date de fin.');
        }
        if ($fin >= $debut->modify('+1 year')) {
            throw new RegleMetierException('La période ne peut pas dépasser un an.');
        }

        return [$debut, $fin];
    }

    // une boutique : seulement ses journées ; sans boutique : toute l'organisation
    public function exporter(Organisation $organisation, ?Boutique $boutique, \DateTimeImmutable $du, \DateTimeImmutable $au): string
    {
        return $this->contenu($this->ventilationJourneeRepository->findTauxPourPeriode($organisation, $boutique, $du, $au));
    }

    public function nomFichier(\DateTimeImmutable $du, \DateTimeImmutable $au): string
    {
        return sprintf('kotak-clotures-%s-%s.csv', $du->format('Ymd'), $au->format('Ymd'));
    }

    // une ligne par journée, boutique et taux, à partir des montants figés à la clôture
    public function contenu(array $ventilations): string
    {
        usort($ventilations, function (VentilationJournee $a, VentilationJournee $b) {
            return [$a->getJournee()->getDate(), $a->getJournee()->getBoutique()->getNom(), $a->getTauxValeur()]
                <=> [$b->getJournee()->getDate(), $b->getJournee()->getBoutique()->getNom(), $b->getTauxValeur()];
        });

        $fichier = fopen('php://temp', 'r+');
        $this->ecrireLigne($fichier, ['Date', 'Boutique', 'Taux', 'Base HT', 'TVA', 'TTC']);

        foreach ($ventilations as $ventilation) {
            $journee = $ventilation->getJournee();
            $this->ecrireLigne($fichier, [
                $journee->getDate()->format('d/m/Y'),
                $this->texte($journee->getBoutique()->getNom()),
                $this->texte($ventilation->getLibelle()),
                $this->montant($ventilation->getMontantHt()),
                $this->montant($ventilation->getMontantTva()),
                $this->montant($ventilation->getMontantTtc()),
            ]);
        }

        rewind($fichier);
        $csv = stream_get_contents($fichier);
        fclose($fichier);

        // le BOM indique à Excel que le fichier est en UTF-8
        return "\u{FEFF}" . $csv;
    }

    // centimes vers euros sans passer par un float : 1234 donne 12,34 et -5 donne -0,05
    public function montant(int $centimes): string
    {
        $signe = $centimes < 0 ? '-' : '';
        $centimes = abs($centimes);

        return $signe . intdiv($centimes, 100) . ',' . str_pad((string) ($centimes % 100), 2, '0', STR_PAD_LEFT);
    }

    // un texte qui commence par = + - @ serait lu comme une formule par Excel
    private function texte(string $valeur): string
    {
        if ($valeur !== '' && in_array($valeur[0], ['=', '+', '-', '@'], true)) {
            return "'" . $valeur;
        }

        return $valeur;
    }

    private function ecrireLigne($fichier, array $valeurs): void
    {
        fputcsv($fichier, $valeurs, ';', '"', '', "\r\n");
    }

    private function lireDate(string $texte): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $texte);

        // refuse aussi les dates impossibles, comme le 31 février
        if ($date === false || $date->format('Y-m-d') !== $texte) {
            return null;
        }

        return $date;
    }
}
