<?php

namespace App\EventListener;

use App\Exception\RegleMetierException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

// sur /api, toute erreur devient {"erreur": "message"} avec le bon code, sans trace technique
// priorité -64 : après la journalisation de Symfony, avant sa page d'erreur
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -64)]
class ErreurApiListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $erreur = $event->getThrowable();

        if ($erreur instanceof RegleMetierException) {
            $code = $erreur->getCode();
            $message = $erreur->getMessage();
        } elseif ($erreur instanceof HttpExceptionInterface) {
            $code = $erreur->getStatusCode();
            $message = match ($code) {
                404 => 'Ressource introuvable.',
                405 => 'Méthode non autorisée.',
                401, 403 => 'Accès refusé.',
                default => 'Requête refusée.',
            };
        } else {
            $code = 500;
            $message = 'Erreur interne du serveur.';
        }

        $event->setResponse(new JsonResponse(['erreur' => $message], $code));
    }
}
