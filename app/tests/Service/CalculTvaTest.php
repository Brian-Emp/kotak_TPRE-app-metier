<?php

namespace App\Tests\Service;

use App\Service\CalculTva;
use PHPUnit\Framework\TestCase;

class CalculTvaTest extends TestCase
{
    public function testTauxReduit(): void
    {
        $calcul = new CalculTva();

        $this->assertSame(55, $calcul->montantTva(1055, 55));
        // 130 x 55 / 1055 = 6,78
        $this->assertSame(7, $calcul->montantTva(130, 55));
    }

    public function testTauxIntermediaire(): void
    {
        $calcul = new CalculTva();

        $this->assertSame(100, $calcul->montantTva(1100, 100));
        // 120 x 100 / 1100 = 10,91
        $this->assertSame(11, $calcul->montantTva(120, 100));
    }

    public function testTauxNormal(): void
    {
        $calcul = new CalculTva();

        $this->assertSame(200, $calcul->montantTva(1200, 200));
        // 490 x 200 / 1200 = 81,67
        $this->assertSame(82, $calcul->montantTva(490, 200));
    }

    public function testMoitieArrondieEnSEloignantDeZero(): void
    {
        $calcul = new CalculTva();

        // 3 x 200 / 1200 = 0,5 et 9 x 200 / 1200 = 1,5
        $this->assertSame(1, $calcul->montantTva(3, 200));
        $this->assertSame(2, $calcul->montantTva(9, 200));
        $this->assertSame(-1, $calcul->montantTva(-3, 200));
        $this->assertSame(-2, $calcul->montantTva(-9, 200));
    }

    public function testMontantsNegatifs(): void
    {
        $calcul = new CalculTva();

        $this->assertSame(-11, $calcul->montantTva(-120, 100));
        $this->assertSame(-7, $calcul->montantTva(-130, 55));
        $this->assertSame(-82, $calcul->montantTva(-490, 200));
    }

    public function testMontantNul(): void
    {
        $calcul = new CalculTva();

        $this->assertSame(0, $calcul->montantTva(0, 55));
        $this->assertSame(0, $calcul->montantTva(0, 200));
    }
}
