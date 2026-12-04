<?php

namespace App\EventListener;

use App\Entity\Utilisateur;
use App\Security\Voter\OrganisationVoter;
use Doctrine\Persistence\Proxy;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\ArgumentResolver\EntityValueResolver;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

// T-15 : une ressource d'une autre organisation ou boutique répond comme une ressource inexistante (404),
// et la tentative est journalisée. Les refus liés à un rôle restent en 403.
// priorité 2 : avant le pare-feu (priorité 1), qui transforme le refus en 403
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 2)]
class AccesRefuseListener
{
    public function __construct(
        private LoggerInterface $logger,
        private Security $security,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $erreur = $event->getThrowable();
        if (!$erreur instanceof AccessDeniedException || !in_array(OrganisationVoter::ACCES, $erreur->getAttributes(), true)) {
            return;
        }

        // une entité chargée par Doctrine peut être un proxy : on garde le nom de la vraie classe
        $sujet = $erreur->getSubject();
        $classe = $sujet instanceof Proxy ? get_parent_class($sujet) : get_debug_type($sujet);

        $utilisateur = $this->security->getUser();
        $requete = $event->getRequest();

        $this->logger->warning('Accès refusé à une ressource hors du périmètre de l\'utilisateur.', [
            'courriel' => $utilisateur instanceof Utilisateur ? $utilisateur->getEmail() : null,
            'methode' => $requete->getMethod(),
            'chemin' => $requete->getPathInfo(),
            'classe' => $classe,
        ]);

        // même erreur que pour un identifiant inexistant
        $event->setThrowable(new NotFoundHttpException(sprintf('"%s" object not found by "%s".', $classe, EntityValueResolver::class)));
    }
}
