<?php

namespace App\Exception;

// refus d'une règle de gestion, avec un message lisible et le code HTTP à renvoyer (422 par défaut)
class RegleMetierException extends \RuntimeException
{
    public function __construct(string $message, int $code = 422, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
