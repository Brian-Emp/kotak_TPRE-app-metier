<?php

namespace App\Entity;

use App\Exception\RegleMetierException;
use App\Repository\ComptageRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// comptage de fin de session : déclaré une fois, puis éventuellement justifié une fois
#[ORM\Entity(repositoryClass: ComptageRepository::class)]
class Comptage
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private SessionCaisse $session;

    // théorique figé au moment de la déclaration
    #[ORM\Column]
    private int $theorique;

    #[ORM\Column]
    private int $compte;

    // théorique moins compté : positif quand il manque de l'argent dans le tiroir
    #[ORM\Column]
    private int $ecart;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $declarePar;

    #[ORM\Column]
    private \DateTimeImmutable $declareLe;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motif = null;

    #[ORM\ManyToOne]
    private ?Utilisateur $justifiePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $justifieLe = null;

    public function __construct(SessionCaisse $session, int $theorique, int $compte, Utilisateur $declarePar, \DateTimeImmutable $declareLe)
    {
        $this->session = $session;
        $this->theorique = $theorique;
        $this->compte = $compte;
        $this->ecart = $theorique - $compte;
        $this->declarePar = $declarePar;
        $this->declareLe = $declareLe;
    }

    public function justifier(Utilisateur $par, string $motif, \DateTimeImmutable $le): void
    {
        if ($this->justifiePar !== null) {
            throw new RegleMetierException('Ce comptage est déjà justifié.', 409);
        }

        $this->justifiePar = $par;
        $this->motif = $motif;
        $this->justifieLe = $le;
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getSession(): SessionCaisse
    {
        return $this->session;
    }

    public function getTheorique(): int
    {
        return $this->theorique;
    }

    public function getCompte(): int
    {
        return $this->compte;
    }

    public function getEcart(): int
    {
        return $this->ecart;
    }

    public function getDeclarePar(): Utilisateur
    {
        return $this->declarePar;
    }

    public function getDeclareLe(): \DateTimeImmutable
    {
        return $this->declareLe;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function getJustifiePar(): ?Utilisateur
    {
        return $this->justifiePar;
    }

    public function getJustifieLe(): ?\DateTimeImmutable
    {
        return $this->justifieLe;
    }
}
