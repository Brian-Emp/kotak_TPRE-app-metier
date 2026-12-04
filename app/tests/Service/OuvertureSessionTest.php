<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Journee;
use App\Entity\SessionCaisse;
use App\Entity\Utilisateur;
use App\Enum\EtatJournee;
use App\Enum\EtatSession;
use App\Exception\RegleMetierException;
use App\Repository\JourneeRepository;
use App\Repository\SessionCaisseRepository;
use App\Service\OuvertureSession;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class OuvertureSessionTest extends TestCase
{
    private function creerCaisse(string $libelle): Caisse
    {
        $boutique = new Boutique();
        $boutique->setNom('Maison Berthier Croix-Rousse');

        $caisse = new Caisse();
        $caisse->setLibelle($libelle);
        $caisse->setActif(true);
        $caisse->setBoutique($boutique);

        return $caisse;
    }

    private function creerUtilisateur(string $nom): Utilisateur
    {
        $utilisateur = new Utilisateur();
        $utilisateur->setNom($nom);

        return $utilisateur;
    }

    private function creerSessionOuverte(Caisse $caisse, Utilisateur $utilisateur, string $heure): SessionCaisse
    {
        $session = new SessionCaisse();
        $session->setCaisse($caisse);
        $session->setUtilisateur($utilisateur);
        $session->setOuverteLe(new \DateTimeImmutable('today ' . $heure));
        $session->setFondInitial(15000);
        $session->setEtat(EtatSession::Ouverte);

        return $session;
    }

    public function testRefusQuandLaCaisseEstDejaOuverte(): void
    {
        $caisse = $this->creerCaisse('Caisse 1');
        $sessionDeLea = $this->creerSessionOuverte($caisse, $this->creerUtilisateur('Léa Fontaine'), '08:12');

        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn($sessionDeLea);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $service = new OuvertureSession($entityManager, $sessionCaisseRepository, $this->createStub(JourneeRepository::class));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('La caisse Caisse 1 est déjà ouverte par Léa Fontaine depuis 08h12.');

        $service->ouvrir($caisse, $this->creerUtilisateur('Hugo Lambert'), 10000);
    }

    public function testRefusQuandLUtilisateurADejaUneSessionOuverte(): void
    {
        $lea = $this->creerUtilisateur('Léa Fontaine');
        $sessionAilleurs = $this->creerSessionOuverte($this->creerCaisse('Caisse 2'), $lea, '07:45');

        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn(null);
        $sessionCaisseRepository->method('findNonClotureeParUtilisateur')->willReturn($sessionAilleurs);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $service = new OuvertureSession($entityManager, $sessionCaisseRepository, $this->createStub(JourneeRepository::class));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Vous avez déjà une session ouverte sur Caisse 2 depuis 07h45.');

        $service->ouvrir($this->creerCaisse('Caisse 1'), $lea, 10000);
    }

    public function testRefusQuandLUtilisateurAUneSessionCompteeNonCloturee(): void
    {
        $lea = $this->creerUtilisateur('Léa Fontaine');
        $sessionComptee = $this->creerSessionOuverte($this->creerCaisse('Caisse 2'), $lea, '07:45');
        $sessionComptee->setEtat(EtatSession::Comptee);

        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn(null);
        $sessionCaisseRepository->method('findNonClotureeParUtilisateur')->willReturn($sessionComptee);

        $service = new OuvertureSession($this->createStub(EntityManagerInterface::class), $sessionCaisseRepository, $this->createStub(JourneeRepository::class));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Votre session sur Caisse 2 est comptée et pas encore clôturée : vous ne pouvez pas en ouvrir une autre.');

        $service->ouvrir($this->creerCaisse('Caisse 1'), $lea, 10000);
    }

    public function testRefusDUnFondNegatif(): void
    {
        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn(null);
        $sessionCaisseRepository->method('findNonClotureeParUtilisateur')->willReturn(null);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $service = new OuvertureSession($entityManager, $sessionCaisseRepository, $this->createStub(JourneeRepository::class));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Le fond de caisse ne peut pas être négatif.');

        $service->ouvrir($this->creerCaisse('Caisse 1'), $this->creerUtilisateur('Léa Fontaine'), -100);
    }

    public function testRefusQuandLaJourneeEstCloturee(): void
    {
        $caisse = $this->creerCaisse('Caisse 1');

        $journeeCloturee = new Journee();
        $journeeCloturee->setBoutique($caisse->getBoutique());
        $journeeCloturee->setDate(new \DateTimeImmutable('today'));
        $journeeCloturee->cloturer(new Utilisateur(), 0, new \DateTimeImmutable());

        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn(null);
        $sessionCaisseRepository->method('findNonClotureeParUtilisateur')->willReturn(null);

        $journeeRepository = $this->createStub(JourneeRepository::class);
        $journeeRepository->method('findParBoutiqueEtDate')->willReturn($journeeCloturee);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $service = new OuvertureSession($entityManager, $sessionCaisseRepository, $journeeRepository);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage(sprintf(
            'La journée du %s est déjà clôturée pour la boutique Maison Berthier Croix-Rousse.',
            (new \DateTimeImmutable('today'))->format('d/m/Y'),
        ));

        $service->ouvrir($caisse, $this->creerUtilisateur('Léa Fontaine'), 10000);
    }

    public function testCreationDeLaJourneeQuandElleNExistePas(): void
    {
        $caisse = $this->creerCaisse('Caisse 1');
        $lea = $this->creerUtilisateur('Léa Fontaine');

        $sessionCaisseRepository = $this->createStub(SessionCaisseRepository::class);
        $sessionCaisseRepository->method('findOuverteParCaisse')->willReturn(null);
        $sessionCaisseRepository->method('findNonClotureeParUtilisateur')->willReturn(null);

        $journeeRepository = $this->createStub(JourneeRepository::class);
        $journeeRepository->method('findParBoutiqueEtDate')->willReturn(null);

        $enregistres = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->exactly(2))
            ->method('persist')
            ->willReturnCallback(function (object $objet) use (&$enregistres) {
                $enregistres[] = $objet;
            });
        $entityManager->expects($this->once())->method('flush');

        $service = new OuvertureSession($entityManager, $sessionCaisseRepository, $journeeRepository);
        $session = $service->ouvrir($caisse, $lea, 15000);

        $journee = $session->getJournee();
        $this->assertInstanceOf(Journee::class, $journee);
        $this->assertSame($caisse->getBoutique(), $journee->getBoutique());
        $this->assertSame(EtatJournee::Ouverte, $journee->getEtat());
        $this->assertEquals(new \DateTimeImmutable('today'), $journee->getDate());
        $this->assertSame([$journee, $session], $enregistres);

        $this->assertSame(EtatSession::Ouverte, $session->getEtat());
        $this->assertSame(15000, $session->getFondInitial());
        $this->assertSame($lea, $session->getUtilisateur());
    }
}
