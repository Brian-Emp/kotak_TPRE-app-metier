<?php

namespace App\Enum;

enum EtatSession: string
{
    case Ouverte = 'ouverte';
    case Comptee = 'comptee';
    case Bloquee = 'bloquee';
    case Cloturee = 'cloturee';
}
