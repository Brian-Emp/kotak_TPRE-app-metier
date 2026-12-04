<?php

namespace App\Entity;

use App\Enum\TypeVentilation;
use App\Repository\VentilationJourneeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// ventilation figée à la clôture de la journée : jamais recalculée ni modifiée
#[ORM\Entity(repositoryClass: VentilationJourneeRepository::class)]
class VentilationJournee
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Journee $journee;

    #[ORM\Column(length: 20, enumType: TypeVentilation::class)]
    private TypeVentilation $type;

    // « 5,5 % » pour un taux, libellé recopié pour un rayon
    #[ORM\Column(length: 100)]
    private string $libelle;

    // en pour mille, seulement pour le type taux
    #[ORM\Column(nullable: true)]
    private ?int $tauxValeur;

    #[ORM\Column]
    private int $montantHt;

    #[ORM\Column]
    private int $montantTva;

    #[ORM\Column]
    private int $montantTtc;

    public function __construct(Journee $journee, TypeVentilation $type, string $libelle, ?int $tauxValeur, int $montantTtc, int $montantTva)
    {
        $this->journee = $journee;
        $this->type = $type;
        $this->libelle = $libelle;
        $this->tauxValeur = $tauxValeur;
        $this->montantTtc = $montantTtc;
        $this->montantTva = $montantTva;
        $this->montantHt = $montantTtc - $montantTva;
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getJournee(): Journee
    {
        return $this->journee;
    }

    public function getType(): TypeVentilation
    {
        return $this->type;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function getTauxValeur(): ?int
    {
        return $this->tauxValeur;
    }

    public function getMontantHt(): int
    {
        return $this->montantHt;
    }

    public function getMontantTva(): int
    {
        return $this->montantTva;
    }

    public function getMontantTtc(): int
    {
        return $this->montantTtc;
    }
}
