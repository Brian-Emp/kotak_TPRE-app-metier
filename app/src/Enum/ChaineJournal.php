<?php

namespace App\Enum;

// les deux chaînes de chaque caisse (F-12)
enum ChaineJournal: string
{
    case Ventes = 'ventes';
    case Mouvements = 'mouvements';
}
