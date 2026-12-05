<?php

namespace App\Tests\Service;

use App\Entity\Boutique;
use App\Entity\Journee;
use App\Entity\Utilisateur;
use App\Entity\VentilationJournee;
use App\Enum\TypeVentilation;
use App\Exception\RegleMetierException;
use App\Repository\VentilationJourneeRepository;
use App\Service\ExportClotures;
use PHPUnit\Framework\TestCase;

class ExportCloturesTest extends TestCase
{
    private function creerService(): ExportClotures
    {
        return new ExportClotures($this->createStub(VentilationJourneeRepository::class));
    }

    private function creerJournee(string $boutique, string $date): Journee
    {
        $laBoutique = new Boutique();
        $laBoutique->setNom($boutique);

        $journee = new Journee();
        $journee->setBoutique($laBoutique);
        $journee->setDate(new \DateTimeImmutable($date));
        $journee->cloturer(new Utilisateur(), 0, new \DateTimeImmutable());

        return $journee;
    }

    private function creerVentilation(Journee $journee, string $libelle, int $taux, int $ttc, int $tva): VentilationJournee
    {
        return new VentilationJournee($journee, TypeVentilation::Taux, $libelle, $taux, $ttc, $tva);
    }

    // lignes du fichier, sans le BOM et sans la ligne vide finale
    private function lignes(string $csv): array
    {
        return explode("\r\n", rtrim(substr($csv, 3), "\r\n"));
    }

    public function testMontants(): void
    {
        $service = $this->creerService();

        $this->assertSame('12,34', $service->montant(1234));
        $this->assertSame('-12,34', $service->montant(-1234));
        $this->assertSame('0,05', $service->montant(5));
        $this->assertSame('-0,05', $service->montant(-5));
        $this->assertSame('0,00', $service->montant(0));
        $this->assertSame('1234,50', $service->montant(123450));
    }

    public function testBomEtEnTete(): void
    {
        $csv = $this->creerService()->contenu([]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertSame(['Date;Boutique;Taux;"Base HT";TVA;TTC'], $this->lignes($csv));
    }

    public function testLigneLueDansLaVentilation(): void
    {
        $journee = $this->creerJournee('Maison Berthier Croix-Rousse', '2026-12-04');
        $csv = $this->creerService()->contenu([$this->creerVentilation($journee, '5,5 %', 55, 1830, 95)]);

        $this->assertSame('04/12/2026;"Maison Berthier Croix-Rousse";"5,5 %";17,35;0,95;18,30', $this->lignes($csv)[1]);
    }

    public function testMontantNegatif(): void
    {
        // une journée où les annulations dépassent les ventes à un taux
        $journee = $this->creerJournee('Croix-Rousse', '2026-12-04');
        $csv = $this->creerService()->contenu([$this->creerVentilation($journee, '20 %', 200, -1200, -200)]);

        $this->assertSame('04/12/2026;Croix-Rousse;"20 %";-10,00;-2,00;-12,00', $this->lignes($csv)[1]);
    }

    public function testNeutralisationDesFormules(): void
    {
        $journee = $this->creerJournee('=HYPERLINK("http://exemple.test")', '2026-12-04');
        $csv = $this->creerService()->contenu([$this->creerVentilation($journee, '10 %', 100, 1100, 100)]);

        $this->assertStringContainsString(";\"'=HYPERLINK(\"\"http://exemple.test\"\")\";", $this->lignes($csv)[1]);
    }

    public function testOrdreParDateBoutiqueEtTaux(): void
    {
        $villeurbanne5 = $this->creerJournee('Villeurbanne', '2026-12-05');
        $croixRousse5 = $this->creerJournee('Croix-Rousse', '2026-12-05');
        $croixRousse4 = $this->creerJournee('Croix-Rousse', '2026-12-04');

        $csv = $this->creerService()->contenu([
            $this->creerVentilation($villeurbanne5, '10 %', 100, 1100, 100),
            $this->creerVentilation($croixRousse5, '20 %', 200, 1200, 200),
            $this->creerVentilation($croixRousse5, '5,5 %', 55, 1055, 55),
            $this->creerVentilation($croixRousse4, '10 %', 100, 1100, 100),
        ]);

        $debuts = array_map(fn($ligne) => implode(';', array_slice(explode(';', $ligne), 0, 3)), array_slice($this->lignes($csv), 1));
        $this->assertSame([
            '04/12/2026;Croix-Rousse;"10 %"',
            '05/12/2026;Croix-Rousse;"5,5 %"',
            '05/12/2026;Croix-Rousse;"20 %"',
            '05/12/2026;Villeurbanne;"10 %"',
        ], $debuts);
    }

    public function testNomDuFichier(): void
    {
        $this->assertSame('kotak-clotures-20261201-20261231.csv', $this->creerService()->nomFichier(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-31')));
    }

    public function testPeriodeInverseeRefusee(): void
    {
        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('La date de début doit précéder la date de fin.');

        $this->creerService()->periode('2026-12-31', '2026-12-01');
    }

    public function testPeriodeDePlusDUnAnRefusee(): void
    {
        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('La période ne peut pas dépasser un an.');

        $this->creerService()->periode('2025-12-01', '2026-12-01');
    }

    public function testDateImpossibleRefusee(): void
    {
        $this->expectException(RegleMetierException::class);

        $this->creerService()->periode('2026-02-31', '2026-03-01');
    }

    public function testPeriodeValide(): void
    {
        [$du, $au] = $this->creerService()->periode('2025-12-02', '2026-12-01');

        $this->assertSame('2025-12-02', $du->format('Y-m-d'));
        $this->assertSame('2026-12-01', $au->format('Y-m-d'));
    }
}
