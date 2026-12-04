<?php

namespace App\Service;

class CalculTva
{
    // TVA contenue dans un montant TTC : TTC x taux / (1000 + taux), taux en pour mille
    // arrondi au centime le plus proche, la moitié s'éloigne de zéro, uniquement en entiers
    public function montantTva(int $montantTtc, int $tauxPourMille): int
    {
        $numerateur = abs($montantTtc) * $tauxPourMille;
        $denominateur = 1000 + $tauxPourMille;

        $tva = intdiv(2 * $numerateur + $denominateur, 2 * $denominateur);

        return $montantTtc < 0 ? -$tva : $tva;
    }
}
