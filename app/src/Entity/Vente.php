<?php

namespace App\Entity;

use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeVente;
use App\Repository\VenteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// RM-01 : le journal ne se modifie jamais, toutes les valeurs sont données au constructeur
#[ORM\Entity(repositoryClass: VenteRepository::class)]
#[ORM\UniqueConstraint(name: 'vente_annulee_unique', columns: ['vente_annulee_id'])]
class Vente
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private SessionCaisse $session;

    #[ORM\Column]
    private \DateTimeImmutable $horodatage;

    #[ORM\Column(length: 20, enumType: TypeVente::class)]
    private TypeVente $type;

    #[ORM\Column(length: 20, enumType: ModeConsommation::class)]
    private ModeConsommation $mode;

    #[ORM\Column(length: 20, enumType: MoyenPaiement::class)]
    private MoyenPaiement $moyenPaiement;

    #[ORM\Column]
    private int $totalTtc;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motif;

    #[ORM\ManyToOne]
    private ?Vente $venteAnnulee;

    /**
     * @var Collection<int, LigneVente>
     */
    #[ORM\OneToMany(targetEntity: LigneVente::class, mappedBy: 'vente', cascade: ['persist'])]
    private Collection $lignes;

    public function __construct(
        SessionCaisse $session,
        \DateTimeImmutable $horodatage,
        TypeVente $type,
        ModeConsommation $mode,
        MoyenPaiement $moyenPaiement,
        int $totalTtc,
        ?string $motif = null,
        ?Vente $venteAnnulee = null,
    ) {
        $this->session = $session;
        $this->horodatage = $horodatage;
        $this->type = $type;
        $this->mode = $mode;
        $this->moyenPaiement = $moyenPaiement;
        $this->totalTtc = $totalTtc;
        $this->motif = $motif;
        $this->venteAnnulee = $venteAnnulee;
        $this->lignes = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getSession(): SessionCaisse
    {
        return $this->session;
    }

    public function getHorodatage(): \DateTimeImmutable
    {
        return $this->horodatage;
    }

    public function getType(): TypeVente
    {
        return $this->type;
    }

    public function getMode(): ModeConsommation
    {
        return $this->mode;
    }

    public function getMoyenPaiement(): MoyenPaiement
    {
        return $this->moyenPaiement;
    }

    public function getTotalTtc(): int
    {
        return $this->totalTtc;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function getVenteAnnulee(): ?Vente
    {
        return $this->venteAnnulee;
    }

    /**
     * @return Collection<int, LigneVente>
     */
    public function getLignes(): Collection
    {
        return $this->lignes;
    }
}
