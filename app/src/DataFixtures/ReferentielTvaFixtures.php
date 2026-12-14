<?php

namespace App\DataFixtures;

use App\Entity\CategorieFiscale;
use App\Entity\RegleTaux;
use App\Entity\TauxTva;
use App\Enum\ModeConsommation;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class ReferentielTvaFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        // Taux TVA en entiers
        $taux = [
            ['code' => 'TVA_REDUITE', 'taux' => 55],
            ['code' => 'TVA_INTERMEDIAIRE', 'taux' => 100],
            ['code' => 'TVA_NORMALE', 'taux' => 200],
        ];
        $tauxParCode = [];

        foreach ($taux as $t) {
            $tauxTva = new TauxTva();
            $tauxTva->setCode($t['code']);
            $tauxTva->setValeur($t['taux']);
            $manager->persist($tauxTva);
            $tauxParCode[$t['code']] = $tauxTva;
        }

        // Catégories de produits
        $categories = [
            'Pain et viennoiserie',
            'Pâtisserie',
            'Produits alimentaires bruts',
            'Boisson sans alcool en contenant fermé',
            'Snacking préparé',
            'Boisson servie',
            'Boisson alcoolisée'
        ];

        $categoriesParLibelle = [];

        foreach ($categories as $libelle) {
            $categorie = new CategorieFiscale();
            $categorie->setLibelle($libelle);
            $manager->persist($categorie);
            $this->addReference($libelle, $categorie);
            $categoriesParLibelle[$libelle] = $categorie;
        }

        $regles = [
            'Pain et viennoiserie' => ['TVA_REDUITE', 'TVA_INTERMEDIAIRE'],
            'Pâtisserie' => ['TVA_REDUITE', 'TVA_INTERMEDIAIRE'],
            'Produits alimentaires bruts' => ['TVA_REDUITE', 'TVA_INTERMEDIAIRE'],
            'Boisson sans alcool en contenant fermé' => ['TVA_REDUITE', 'TVA_REDUITE'],
            'Snacking préparé' => ['TVA_INTERMEDIAIRE', 'TVA_INTERMEDIAIRE'],
            'Boisson servie' => ['TVA_INTERMEDIAIRE', 'TVA_INTERMEDIAIRE'],
            'Boisson alcoolisée' => ['TVA_NORMALE', 'TVA_NORMALE']
        ];

        foreach ($regles as $libelle => $codes) {
            $aEmporter = new RegleTaux();
            $aEmporter->setCategorieFiscale($categoriesParLibelle[$libelle]);
            $aEmporter->setMode(ModeConsommation::AEmporter);
            $aEmporter->setTaux($tauxParCode[$codes[0]]);
            $manager->persist($aEmporter);

            $surPlace = new RegleTaux();
            $surPlace->setCategorieFiscale($categoriesParLibelle[$libelle]);
            $surPlace->setMode(ModeConsommation::SurPlace);
            $surPlace->setTaux($tauxParCode[$codes[1]]);
            $manager->persist($surPlace);
        }

        $manager->flush();
    }
}
