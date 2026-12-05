<?php

namespace App\Entity;

use App\Enum\EtatSession;
use App\Repository\SessionCaisseRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: SessionCaisseRepository::class)]
#[ORM\UniqueConstraint(name: 'session_caisse_ouverte_unique', columns: ['caisse_ouverte'])]
#[ORM\UniqueConstraint(name: 'session_utilisateur_ouvert_unique', columns: ['utilisateur_ouvert'])]
// T-13 : le tableau de bord cherche les sessions non clôturées, rares parmi des milliers
#[ORM\Index(name: 'session_caisse_etat_idx', columns: ['etat'])]
class SessionCaisse
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Caisse $caisse = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Utilisateur $utilisateur = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Journee $journee = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $ouverteLe = null;

    #[ORM\Column]
    private ?int $fondInitial = null;

    #[ORM\Column(length: 20, enumType: EtatSession::class)]
    private ?EtatSession $etat = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $clotureeLe = null;

    // RM-02 : colonnes calculées par MySQL, une seule session ouverte par caisse et par utilisateur
    #[ORM\Column(
        type: UuidType::NAME,
        nullable: true,
        insertable: false,
        updatable: false,
        generated: 'ALWAYS',
        columnDefinition: "BINARY(16) GENERATED ALWAYS AS (IF(etat = 'ouverte', caisse_id, NULL)) STORED",
    )]
    private ?Uuid $caisseOuverte = null;

    #[ORM\Column(
        type: UuidType::NAME,
        nullable: true,
        insertable: false,
        updatable: false,
        generated: 'ALWAYS',
        columnDefinition: "BINARY(16) GENERATED ALWAYS AS (IF(etat = 'ouverte', utilisateur_id, NULL)) STORED",
    )]
    private ?Uuid $utilisateurOuvert = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getCaisse(): ?Caisse
    {
        return $this->caisse;
    }

    public function setCaisse(?Caisse $caisse): static
    {
        $this->caisse = $caisse;

        return $this;
    }

    public function getUtilisateur(): ?Utilisateur
    {
        return $this->utilisateur;
    }

    public function setUtilisateur(?Utilisateur $utilisateur): static
    {
        $this->utilisateur = $utilisateur;

        return $this;
    }

    public function getJournee(): ?Journee
    {
        return $this->journee;
    }

    public function setJournee(?Journee $journee): static
    {
        $this->journee = $journee;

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

    public function getFondInitial(): ?int
    {
        return $this->fondInitial;
    }

    public function setFondInitial(int $fondInitial): static
    {
        $this->fondInitial = $fondInitial;

        return $this;
    }

    public function getEtat(): ?EtatSession
    {
        return $this->etat;
    }

    public function setEtat(EtatSession $etat): static
    {
        $this->etat = $etat;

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
}
