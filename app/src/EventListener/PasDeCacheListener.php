<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

// le navigateur ne garde aucune page : après la déconnexion, le bouton Précédent redemande la page,
// et le serveur renvoie vers la connexion. L'API, sans navigateur ni session, n'est pas concernée.
// priorité 0 : avant le listener de session de Symfony (-1000), qui ajoute ses directives sans retirer no-store
#[AsEventListener(event: KernelEvents::RESPONSE)]
class PasDeCacheListener
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $event->getResponse()->headers->addCacheControlDirective('no-store');
    }
}
