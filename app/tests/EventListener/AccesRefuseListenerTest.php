<?php

namespace App\Tests\EventListener;

use App\Entity\Boutique;
use App\Entity\Utilisateur;
use App\EventListener\AccesRefuseListener;
use App\Security\Voter\OrganisationVoter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class AccesRefuseListenerTest extends TestCase
{
    private function creerEvenement(array $attributs, mixed $sujet): ExceptionEvent
    {
        $refus = new AccessDeniedException();
        $refus->setAttributes($attributs);
        $refus->setSubject($sujet);

        return new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create('/boutiques/01a24196-a254-73be-a220-c5fc437e7474'),
            HttpKernelInterface::MAIN_REQUEST,
            $refus,
        );
    }

    private function creerSecurity(): Security
    {
        $claire = new Utilisateur();
        $claire->setEmail('claire.berthier@maison-berthier.test');

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($claire);

        return $security;
    }

    public function testRefusDuVoterDevientUne404Journalisee(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->anything(), [
                'courriel' => 'claire.berthier@maison-berthier.test',
                'methode' => 'GET',
                'chemin' => '/boutiques/01a24196-a254-73be-a220-c5fc437e7474',
                'classe' => Boutique::class,
            ]);

        $evenement = $this->creerEvenement([OrganisationVoter::ACCES], new Boutique());
        (new AccesRefuseListener($logger, $this->creerSecurity()))($evenement);

        $this->assertInstanceOf(NotFoundHttpException::class, $evenement->getThrowable());
        $this->assertSame(404, $evenement->getThrowable()->getStatusCode());
        $this->assertStringStartsWith('"App\Entity\Boutique" object not found by', $evenement->getThrowable()->getMessage());
    }

    public function testRefusDUnRoleResteUn403(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $evenement = $this->creerEvenement(['ROLE_GERANTE'], null);
        (new AccesRefuseListener($logger, $this->creerSecurity()))($evenement);

        $this->assertInstanceOf(AccessDeniedException::class, $evenement->getThrowable());
    }
}
