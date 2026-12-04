<?php

namespace App\Entity;

use App\Enum\EtatJournee;
use App\Repository\JourneeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: JourneeRepository::class)]
#[ORM\UniqueConstraint(name: 'journee_unique', columns: ['boutique_id', 'date'])]
class Journee
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Boutique $boutique = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(length: 20, enumType: EtatJournee::class)]
    private ?EtatJournee $etat = null;

    #[ORM\Column(nullable: true)]
    private ?int $totalTtc = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $clotureeLe = null;

    #[ORM\ManyToOne]
    private ?Utilisateur $clotureePar = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getBoutique(): ?Boutique
    {
        return $this->boutique;
    }

    public function setBoutique(?Boutique $boutique): static
    {
        $this->boutique = $boutique;

        return $this;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getEtat(): ?EtatJournee
    {
        return $this->etat;
    }

    public function setEtat(EtatJournee $etat): static
    {
        $this->etat = $etat;

        return $this;
    }

    public function getTotalTtc(): ?int
    {
        return $this->totalTtc;
    }

    public function setTotalTtc(?int $totalTtc): static
    {
        $this->totalTtc = $totalTtc;

        return $this;
    }

    public function getClotureeLe(): ?\DateTimeImmutable
    {
        return $this->clotureeLe;
    }

    public function setClotureeLe(?\DateTimeImmutable $clotureeLe): static
    {
        $this->clotureeLe = $clotureeLe;

        return $this;
    }

    public function getClotureePar(): ?Utilisateur
    {
        return $this->clotureePar;
    }

    public function setClotureePar(?Utilisateur $clotureePar): static
    {
        $this->clotureePar = $clotureePar;

        return $this;
    }
}
