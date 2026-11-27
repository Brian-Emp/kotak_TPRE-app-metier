<?php

namespace App\Entity;

use App\Enum\EtatOrganisation;
use App\Repository\OrganisationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: OrganisationRepository::class)]
class Organisation
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\Column(length: 255)]
    private ?string $raisonSociale = null;

    #[ORM\Column(length: 30, unique: true)]
    private ?string $identifiantClient = null;

    #[ORM\Column(length: 20, enumType: EtatOrganisation::class)]
    private ?EtatOrganisation $etat = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $ouverteLe = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getRaisonSociale(): ?string
    {
        return $this->raisonSociale;
    }

    public function setRaisonSociale(string $raisonSociale): static
    {
        $this->raisonSociale = $raisonSociale;

        return $this;
    }

    public function getIdentifiantClient(): ?string
    {
        return $this->identifiantClient;
    }

    public function setIdentifiantClient(string $identifiantClient): static
    {
        $this->identifiantClient = $identifiantClient;

        return $this;
    }

    public function getEtat(): ?EtatOrganisation
    {
        return $this->etat;
    }

    public function setEtat(EtatOrganisation $etat): static
    {
        $this->etat = $etat;

        return $this;
    }

    public function getOuverteLe(): ?\DateTimeImmutable
    {
        return $this->ouverteLe;
    }

    public function setOuverteLe(\DateTimeImmutable $ouverteLe): static
    {
        $this->ouverteLe = $ouverteLe;

        return $this;
    }
}
