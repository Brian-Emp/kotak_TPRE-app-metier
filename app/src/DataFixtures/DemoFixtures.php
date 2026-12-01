<?php

namespace App\DataFixtures;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\CategorieFiscale;
use App\Entity\Organisation;
use App\Entity\Produit;
use App\Entity\Rayon;
use App\Entity\Utilisateur;
use App\Enum\EtatOrganisation;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class DemoFixtures extends Fixture implements DependentFixtureInterface
{
    public function __construct(
        private UserPasswordHasherInterface $hasher,
        #[Autowire(env: 'KOTAK_MOT_DE_PASSE_DEMO')]
        private string $motDePasseDemo,
    ) {
    }

    public function getDependencies(): array
    {
        return [ReferentielTvaFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        // Maison Berthier
        $berthier = new Organisation();
        $berthier->setRaisonSociale('Maison Berthier');
        $berthier->setIdentifiantClient('BERTHIER');
        $berthier->setEtat(EtatOrganisation::Active);
        $berthier->setOuverteLe(new \DateTimeImmutable('2026-09-01'));
        $manager->persist($berthier);

        // Prix en centimes
        $produitsParRayon = [
            'Boulangerie-pâtisserie' => [
                ['Baguette tradition', 130, 'Pain et viennoiserie'],
                ['Pain de campagne 400 g', 320, 'Pain et viennoiserie'],
                ['Croissant au beurre', 120, 'Pain et viennoiserie'],
                ['Pain au chocolat', 140, 'Pain et viennoiserie'],
                ['Éclair au chocolat', 320, 'Pâtisserie'],
                ['Tartelette aux fraises', 450, 'Pâtisserie'],
            ],
            'Traiteur et snacking' => [
                ['Sandwich jambon-beurre', 490, 'Snacking préparé'],
                ['Sandwich poulet-crudités', 590, 'Snacking préparé'],
                ['Quiche lorraine', 420, 'Snacking préparé'],
                ['Croque-monsieur', 480, 'Snacking préparé'],
                ['Salade César', 750, 'Snacking préparé'],
                ['Wrap thon-avocat', 620, 'Snacking préparé'],
            ],
            'Coin café' => [
                ['Expresso', 160, 'Boisson servie'],
                ['Café crème', 280, 'Boisson servie'],
                ['Cappuccino', 350, 'Boisson servie'],
                ['Chocolat chaud', 320, 'Boisson servie'],
                ['Eau minérale 50 cl', 150, 'Boisson sans alcool en contenant fermé'],
                ['Limonade artisanale 33 cl', 290, 'Boisson sans alcool en contenant fermé'],
                ['Bière blonde 25 cl', 400, 'Boisson alcoolisée'],
                ['Vin rouge 12 cl', 550, 'Boisson alcoolisée'],
            ],
        ];

        $boutiquesBerthier = [
            [
                'nom' => 'Maison Berthier Croix-Rousse',
                'adresse' => '18 rue des Tisserands, 69004 Lyon',
                'responsable' => ['Julien Mercier', 'julien.mercier@maison-berthier.test'],
                'caissiers' => [
                    ['Léa Fontaine', 'lea.fontaine@maison-berthier.test'],
                    ['Hugo Lambert', 'hugo.lambert@maison-berthier.test'],
                ],
            ],
            [
                'nom' => 'Maison Berthier Villeurbanne',
                'adresse' => '42 avenue des Platanes, 69100 Villeurbanne',
                'responsable' => ['Sophie Garnier', 'sophie.garnier@maison-berthier.test'],
                'caissiers' => [
                    ['Nicolas Roux', 'nicolas.roux@maison-berthier.test'],
                    ['Inès Perrin', 'ines.perrin@maison-berthier.test'],
                ],
            ],
        ];

        foreach ($boutiquesBerthier as $donnees) {
            $boutique = new Boutique();
            $boutique->setNom($donnees['nom']);
            $boutique->setAdresse($donnees['adresse']);
            $boutique->setSeuilEcart(500);
            $boutique->setOrganisation($berthier);
            $manager->persist($boutique);

            foreach ($produitsParRayon as $libelleRayon => $produits) {
                $rayon = new Rayon();
                $rayon->setLibelle($libelleRayon);
                $rayon->setBoutique($boutique);
                $manager->persist($rayon);

                foreach ($produits as $p) {
                    $produit = new Produit();
                    $produit->setLibelle($p[0]);
                    $produit->setPrixTtc($p[1]);
                    $produit->setActif(true);
                    $produit->setRayon($rayon);
                    $produit->setCategorieFiscale($this->getReference($p[2], CategorieFiscale::class));
                    $manager->persist($produit);
                }
            }

            foreach (['Caisse 1', 'Caisse 2'] as $libelleCaisse) {
                $caisse = new Caisse();
                $caisse->setLibelle($libelleCaisse);
                $caisse->setActif(true);
                $caisse->setBoutique($boutique);
                $manager->persist($caisse);
            }

            $personnel = [[$donnees['responsable'], 'ROLE_RESPONSABLE']];
            foreach ($donnees['caissiers'] as $caissier) {
                $personnel[] = [$caissier, 'ROLE_CAISSIER'];
            }

            foreach ($personnel as $membre) {
                $utilisateur = new Utilisateur();
                $utilisateur->setNom($membre[0][0]);
                $utilisateur->setEmail($membre[0][1]);
                $utilisateur->setRoles([$membre[1]]);
                $utilisateur->setPassword($this->hasher->hashPassword($utilisateur, $this->motDePasseDemo));
                $utilisateur->setActif(true);
                $utilisateur->setOrganisation($berthier);
                $utilisateur->setBoutique($boutique);
                $manager->persist($utilisateur);
            }
        }

        $direction = [
            ['Claire Berthier', 'claire.berthier@maison-berthier.test', 'ROLE_GERANTE'],
            ['Marc Dupuis', 'marc.dupuis@maison-berthier.test', 'ROLE_COMPTABLE'],
        ];

        foreach ($direction as $d) {
            $utilisateur = new Utilisateur();
            $utilisateur->setNom($d[0]);
            $utilisateur->setEmail($d[1]);
            $utilisateur->setRoles([$d[2]]);
            $utilisateur->setPassword($this->hasher->hashPassword($utilisateur, $this->motDePasseDemo));
            $utilisateur->setActif(true);
            $utilisateur->setOrganisation($berthier);
            $manager->persist($utilisateur);
        }

        // Boucherie Martin
        $martin = new Organisation();
        $martin->setRaisonSociale('Boucherie Martin');
        $martin->setIdentifiantClient('MARTIN');
        $martin->setEtat(EtatOrganisation::Active);
        $martin->setOuverteLe(new \DateTimeImmutable('2026-10-01'));
        $manager->persist($martin);

        $boutiqueMartin = new Boutique();
        $boutiqueMartin->setNom('Boucherie Martin');
        $boutiqueMartin->setAdresse('7 place du Marché, 69300 Caluire-et-Cuire');
        $boutiqueMartin->setSeuilEcart(500);
        $boutiqueMartin->setOrganisation($martin);
        $manager->persist($boutiqueMartin);

        $rayonBoucherie = new Rayon();
        $rayonBoucherie->setLibelle('Boucherie');
        $rayonBoucherie->setBoutique($boutiqueMartin);
        $manager->persist($rayonBoucherie);

        $caisseMartin = new Caisse();
        $caisseMartin->setLibelle('Caisse 1');
        $caisseMartin->setActif(true);
        $caisseMartin->setBoutique($boutiqueMartin);
        $manager->persist($caisseMartin);

        $produitsBoucherie = [
            ['Entrecôte 300 g', 1190],
            ['Steak haché 2 x 125 g', 650],
            ['Saucisses de Toulouse 500 g', 790],
        ];

        foreach ($produitsBoucherie as $p) {
            $produit = new Produit();
            $produit->setLibelle($p[0]);
            $produit->setPrixTtc($p[1]);
            $produit->setActif(true);
            $produit->setRayon($rayonBoucherie);
            $produit->setCategorieFiscale($this->getReference('Produits alimentaires bruts', CategorieFiscale::class));
            $manager->persist($produit);
        }

        $gerantMartin = new Utilisateur();
        $gerantMartin->setNom('Paul Martin');
        $gerantMartin->setEmail('paul.martin@boucherie-martin.test');
        $gerantMartin->setRoles(['ROLE_GERANTE']);
        $gerantMartin->setPassword($this->hasher->hashPassword($gerantMartin, $this->motDePasseDemo));
        $gerantMartin->setActif(true);
        $gerantMartin->setOrganisation($martin);
        $manager->persist($gerantMartin);

        // Administrateur éditeur
        $admin = new Utilisateur();
        $admin->setNom('Administrateur Kotak');
        $admin->setEmail('admin@kotak.test');
        $admin->setRoles(['ROLE_EDITEUR']);
        $admin->setPassword($this->hasher->hashPassword($admin, $this->motDePasseDemo));
        $admin->setActif(true);
        $manager->persist($admin);

        $manager->flush();
    }
}
