<?php

namespace App\Entity;

use App\Enum\ModeConsommation;
use App\Repository\RegleTauxRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: RegleTauxRepository::class)]
#[ORM\UniqueConstraint(name: 'regle_unique', columns: ['categorie_fiscale_id', 'mode'])]
class RegleTaux
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?CategorieFiscale $categorieFiscale = null;

    #[ORM\Column(enumType: ModeConsommation::class)]
    private ?ModeConsommation $mode = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?TauxTva $taux = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getCategorieFiscale(): ?CategorieFiscale
    {
        return $this->categorieFiscale;
    }

    public function setCategorieFiscale(?CategorieFiscale $categorieFiscale): static
    {
        $this->categorieFiscale = $categorieFiscale;

        return $this;
    }

    public function getMode(): ?ModeConsommation
    {
        return $this->mode;
    }

    public function setMode(ModeConsommation $mode): static
    {
        $this->mode = $mode;

        return $this;
    }

    public function getTaux(): ?TauxTva
    {
        return $this->taux;
    }

    public function setTaux(?TauxTva $taux): static
    {
        $this->taux = $taux;

        return $this;
    }
}
