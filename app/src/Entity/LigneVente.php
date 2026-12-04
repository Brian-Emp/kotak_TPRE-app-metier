<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// libellé, prix et taux sont recopiés : un changement du catalogue ne touche pas le journal
#[ORM\Entity]
class LigneVente
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(inversedBy: 'lignes')]
    #[ORM\JoinColumn(nullable: false)]
    private Vente $vente;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Produit $produit;

    #[ORM\Column(length: 150)]
    private string $libelle;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Rayon $rayon;

    #[ORM\Column(length: 100)]
    private string $rayonLibelle;

    #[ORM\Column]
    private int $quantite;

    #[ORM\Column]
    private int $prixUnitaireTtc;

    #[ORM\Column]
    private int $tauxValeur;

    #[ORM\Column]
    private int $montantTtc;

    #[ORM\Column]
    private int $montantTva;

    public function __construct(
        Vente $vente,
        Produit $produit,
        string $libelle,
        Rayon $rayon,
        string $rayonLibelle,
        int $quantite,
        int $prixUnitaireTtc,
        int $tauxValeur,
        int $montantTtc,
        int $montantTva,
    ) {
        $this->vente = $vente;
        $this->produit = $produit;
        $this->libelle = $libelle;
        $this->rayon = $rayon;
        $this->rayonLibelle = $rayonLibelle;
        $this->quantite = $quantite;
        $this->prixUnitaireTtc = $prixUnitaireTtc;
        $this->tauxValeur = $tauxValeur;
        $this->montantTtc = $montantTtc;
        $this->montantTva = $montantTva;

        $vente->getLignes()->add($this);
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getVente(): Vente
    {
        return $this->vente;
    }

    public function getProduit(): Produit
    {
        return $this->produit;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function getRayon(): Rayon
    {
        return $this->rayon;
    }

    public function getRayonLibelle(): string
    {
        return $this->rayonLibelle;
    }

    public function getQuantite(): int
    {
        return $this->quantite;
    }

    public function getPrixUnitaireTtc(): int
    {
        return $this->prixUnitaireTtc;
    }

    public function getTauxValeur(): int
    {
        return $this->tauxValeur;
    }

    public function getMontantTtc(): int
    {
        return $this->montantTtc;
    }

    public function getMontantTva(): int
    {
        return $this->montantTva;
    }
}
