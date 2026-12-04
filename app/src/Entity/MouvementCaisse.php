<?php

namespace App\Entity;

use App\Enum\TypeMouvement;
use App\Repository\MouvementCaisseRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// appoint ou prélèvement d'espèces, jamais modifié après coup
#[ORM\Entity(repositoryClass: MouvementCaisseRepository::class)]
class MouvementCaisse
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

    #[ORM\Column(length: 20, enumType: TypeMouvement::class)]
    private TypeMouvement $type;

    #[ORM\Column]
    private int $montant;

    #[ORM\Column(length: 255)]
    private string $motif;

    public function __construct(SessionCaisse $session, \DateTimeImmutable $horodatage, TypeMouvement $type, int $montant, string $motif)
    {
        $this->session = $session;
        $this->horodatage = $horodatage;
        $this->type = $type;
        $this->montant = $montant;
        $this->motif = $motif;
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

    public function getType(): TypeMouvement
    {
        return $this->type;
    }

    public function getMontant(): int
    {
        return $this->montant;
    }

    public function getMotif(): string
    {
        return $this->motif;
    }
}
