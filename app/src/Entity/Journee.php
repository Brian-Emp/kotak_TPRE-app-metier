<?php

namespace App\Entity;

use App\Enum\EtatJournee;
use App\Exception\RegleMetierException;
use App\Repository\JourneeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: JourneeRepository::class)]
#[ORM\UniqueConstraint(name: 'journee_unique', columns: ['boutique_id', 'date'])]
// T-13 : chiffre du jour et de la veille, cherchés par date pour toutes les boutiques
#[ORM\Index(name: 'journee_date_idx', columns: ['date'])]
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
    // une journée naît ouverte ; seule cloturer() la fait changer d'état
    private ?EtatJournee $etat = EtatJournee::Ouverte;

    #[ORM\Column(nullable: true)]
    private ?int $totalTtc = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $clotureeLe = null;

    #[ORM\ManyToOne]
    private ?Utilisateur $clotureePar = null;

    // RM-04 : une journée se clôture une seule fois ; total, auteur et date ne bougent plus ensuite
    public function cloturer(Utilisateur $par, int $totalTtc, \DateTimeImmutable $le): void
    {
        if ($this->etat === EtatJournee::Cloturee) {
            throw new RegleMetierException('Cette journée est déjà clôturée.', 409);
        }

        $this->etat = EtatJournee::Cloturee;
        $this->totalTtc = $totalTtc;
        $this->clotureePar = $par;
        $this->clotureeLe = $le;
    }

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

    public function getTotalTtc(): ?int
    {
        return $this->totalTtc;
    }

    public function getClotureeLe(): ?\DateTimeImmutable
    {
        return $this->clotureeLe;
    }

    public function getClotureePar(): ?Utilisateur
    {
        return $this->clotureePar;
    }

}
