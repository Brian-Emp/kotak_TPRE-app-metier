<?php

namespace App\Entity;

use App\Enum\TypeMouvement;
use App\Repository\MouvementCaisseRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// appoint ou prélèvement d'espèces, jamais modifié après coup
#[ORM\Entity(repositoryClass: MouvementCaisseRepository::class)]
#[ORM\UniqueConstraint(name: 'mouvement_caisse_numero_unique', columns: ['caisse_id', 'numero'])]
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

    // F-12 : chaînage des mouvements de la caisse, voir App\Service\Chainage
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Caisse $caisse;

    #[ORM\Column]
    private int $numero;

    #[ORM\Column(length: 64)]
    private string $condensePrecedent;

    #[ORM\Column(length: 64)]
    private string $condense;

    #[ORM\Column]
    private \DateTimeImmutable $horodatage;

    #[ORM\Column(length: 20, enumType: TypeMouvement::class)]
    private TypeMouvement $type;

    #[ORM\Column]
    private int $montant;

    #[ORM\Column(length: 255)]
    private string $motif;

    public function __construct(SessionCaisse $session, int $numero, string $condensePrecedent, \DateTimeImmutable $horodatage, TypeMouvement $type, int $montant, string $motif)
    {
        $this->session = $session;
        $this->caisse = $session->getCaisse();
        $this->numero = $numero;
        $this->condensePrecedent = $condensePrecedent;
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

    public function getCaisse(): Caisse
    {
        return $this->caisse;
    }

    public function getNumero(): int
    {
        return $this->numero;
    }

    public function getCondensePrecedent(): string
    {
        return $this->condensePrecedent;
    }

    public function getCondense(): string
    {
        return $this->condense;
    }

    // posé une seule fois, juste après la construction, comme pour la vente
    public function sceller(string $condense): void
    {
        if (isset($this->condense)) {
            throw new \LogicException('Ce mouvement est déjà scellé.');
        }

        $this->condense = $condense;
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
