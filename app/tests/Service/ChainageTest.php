<?php

namespace App\Tests\Service;

use App\Entity\Caisse;
use App\Entity\LigneVente;
use App\Entity\MouvementCaisse;
use App\Entity\Produit;
use App\Entity\Rayon;
use App\Entity\SessionCaisse;
use App\Entity\Vente;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeMouvement;
use App\Enum\TypeVente;
use App\Service\Chainage;
use PHPUnit\Framework\TestCase;

class ChainageTest extends TestCase
{
    private SessionCaisse $session;
    private Rayon $rayon;
    private Produit $croissant;
    private Produit $baguette;
    private \DateTimeImmutable $horodatage;

    protected function setUp(): void
    {
        $this->session = new SessionCaisse();
        $this->session->setCaisse(new Caisse());

        $this->rayon = new Rayon();
        $this->croissant = new Produit();
        $this->baguette = new Produit();
        $this->horodatage = new \DateTimeImmutable('2026-12-05 10:15:30.123456');
    }

    // lignes : liste de [produit, libellé, quantité, prix]
    private function vente(array $lignes, int $total = 370, ?string $motif = null, string $precedent = Chainage::CONDENSE_INITIAL): Vente
    {
        $vente = new Vente($this->session, 1, $precedent, $this->horodatage, TypeVente::Vente, ModeConsommation::AEmporter, MoyenPaiement::Especes, $total, $motif);
        foreach ($lignes as [$produit, $libelle, $quantite, $prix]) {
            new LigneVente($vente, $produit, $libelle, $this->rayon, 'Boulangerie-pâtisserie', $quantite, $prix, 55, $quantite * $prix, 0);
        }

        return $vente;
    }

    private function lignesParDefaut(): array
    {
        return [[$this->croissant, 'Croissant au beurre', 1, 120], [$this->baguette, 'Baguette tradition', 2, 125]];
    }

    private function mouvement(int $montant, string $motif): MouvementCaisse
    {
        return new MouvementCaisse($this->session, 1, Chainage::CONDENSE_INITIAL, $this->horodatage, TypeMouvement::Appoint, $montant, $motif);
    }

    public function testMemeVenteMemeCondense(): void
    {
        $chainage = new Chainage();

        $condense = $chainage->condenseVente($this->vente($this->lignesParDefaut()));

        $this->assertSame($condense, $chainage->condenseVente($this->vente($this->lignesParDefaut())));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $condense);
    }

    public function testUnChampModifieChangeLeCondense(): void
    {
        $chainage = new Chainage();
        $reference = $chainage->condenseVente($this->vente($this->lignesParDefaut()));

        $autreMontant = $chainage->condenseVente($this->vente($this->lignesParDefaut(), 371));
        $autreMotif = $chainage->condenseVente($this->vente($this->lignesParDefaut(), 370, 'Erreur de saisie'));
        $autreQuantite = $chainage->condenseVente($this->vente([[$this->croissant, 'Croissant au beurre', 2, 120], [$this->baguette, 'Baguette tradition', 2, 125]]));
        $autrePrecedent = $chainage->condenseVente($this->vente($this->lignesParDefaut(), 370, null, str_repeat('a', 64)));

        $this->assertNotSame($reference, $autreMontant);
        $this->assertNotSame($reference, $autreMotif);
        $this->assertNotSame($reference, $autreQuantite);
        $this->assertNotSame($reference, $autrePrecedent);
    }

    public function testOrdreDesLignesSansEffet(): void
    {
        $chainage = new Chainage();
        [$premiere, $seconde] = $this->lignesParDefaut();

        $this->assertSame(
            $chainage->condenseVente($this->vente([$premiere, $seconde])),
            $chainage->condenseVente($this->vente([$seconde, $premiere])),
        );
    }

    public function testLesMicrosecondesSontIgnorees(): void
    {
        // MySQL ne garde pas les microsecondes : la vente relue doit donner le même condensé
        $chainage = new Chainage();
        $avant = $chainage->condenseVente($this->vente($this->lignesParDefaut()));

        $this->horodatage = new \DateTimeImmutable('2026-12-05 10:15:30');

        $this->assertSame($avant, $chainage->condenseVente($this->vente($this->lignesParDefaut())));
    }

    public function testUnSeparateurDansUnTexteNeCreePasDeCollision(): void
    {
        $chainage = new Chainage();

        // pour une vente, le libellé de la ligne est suivi du rayon : avec « | », « Croissant|Viennoiserie » + « »
        // et « Croissant » + « Viennoiserie| » donnaient la même chaîne
        $this->assertNotSame(
            $chainage->condenseVente($this->venteUneLigne('Croissant|Viennoiserie', '')),
            $chainage->condenseVente($this->venteUneLigne('Croissant', 'Viennoiserie|')),
        );
    }

    private function venteUneLigne(string $libelle, string $rayon): Vente
    {
        $vente = new Vente($this->session, 1, Chainage::CONDENSE_INITIAL, $this->horodatage, TypeVente::Vente, ModeConsommation::AEmporter, MoyenPaiement::Especes, 120);
        new LigneVente($vente, $this->croissant, $libelle, $this->rayon, $rayon, 1, 120, 55, 120, 6);

        return $vente;
    }

    public function testPremiereEcritureAvecCondensePrecedentAZero(): void
    {
        $this->assertSame(str_repeat('0', 64), Chainage::CONDENSE_INITIAL);
        $this->assertSame(Chainage::CONDENSE_INITIAL, $this->mouvement(2000, 'Monnaie')->getCondensePrecedent());
    }

    public function testCondenseDuMouvement(): void
    {
        $chainage = new Chainage();
        $reference = $chainage->condenseMouvement($this->mouvement(2000, 'Monnaie'));

        $this->assertSame($reference, $chainage->condenseMouvement($this->mouvement(2000, 'Monnaie')));
        $this->assertNotSame($reference, $chainage->condenseMouvement($this->mouvement(2001, 'Monnaie')));
        $this->assertNotSame($reference, $chainage->condenseMouvement($this->mouvement(2000, 'Monnaie du coffre')));
    }

    public function testUneEcritureNeSeScellePasDeuxFois(): void
    {
        $mouvement = $this->mouvement(2000, 'Monnaie');
        $mouvement->sceller((new Chainage())->condenseMouvement($mouvement));

        $this->expectException(\LogicException::class);
        $mouvement->sceller(str_repeat('b', 64));
    }
}
