<?php

namespace App\Enum;

enum MoyenPaiement: string
{
    case Especes = 'especes';
    case Carte = 'carte';
    case TitreRestaurant = 'titre_restaurant';
}
