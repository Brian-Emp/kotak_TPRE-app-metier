<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Organisation;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use App\Service\ClotureSession;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class ClotureSessionTest extends TestCase
{
    private Utilisateur $hugo;
    private SessionCaisse $session;

    protected function setUp(): void
    {
        $boutique = new Boutique();
        $boutique->setOrganisation(new Organisation());

        $caisse = new Caisse();
        $caisse->setBoutique($boutique);

        $this->hugo = new Utilisateur();
        $this->hugo->setRoles(['ROLE_CAISSIER']);

        $this->session = new SessionCaisse();
        $this->session->setCaisse($caisse);
        $this->session->setUtilisateur($this->hugo);
    }

    public function testRefusSiLaSessionEstOuverte(): void
    {
        $this->session->setEtat(EtatSession::Ouverte);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Seule une session comptée peut être clôturée.');

        (new ClotureSession($entityManager))->cloturer($this->session, $this->hugo);
    }

    public function testRefusSiLaSessionEstBloquee(): void
    {
        $this->session->setEtat(EtatSession::Bloquee);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionCode(409);

        (new ClotureSession($this->createStub(EntityManagerInterface::class)))->cloturer($this->session, $this->hugo);
    }

    public function testClotureDUneSessionComptee(): void
    {
        $this->session->setEtat(EtatSession::Comptee);

        (new ClotureSession($this->createStub(EntityManagerInterface::class)))->cloturer($this->session, $this->hugo);

        $this->assertSame(EtatSession::Cloturee, $this->session->getEtat());
        $this->assertNotNull($this->session->getClotureeLe());
    }
}
