<?php

namespace App\Entity;

use App\Enum\ChaineJournal;
use App\Repository\AncrageClotureRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// F-12 : fin de chaîne relevée à la clôture de la journée ; une écriture supprimée ensuite se voit
#[ORM\Entity(repositoryClass: AncrageClotureRepository::class)]
#[ORM\UniqueConstraint(name: 'ancrage_journee_caisse_chaine_unique', columns: ['journee_id', 'caisse_id', 'chaine'])]
class AncrageCloture
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Journee $journee;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Caisse $caisse;

    #[ORM\Column(length: 20, enumType: ChaineJournal::class)]
    private ChaineJournal $chaine;

    #[ORM\Column]
    private int $dernierNumero;

    #[ORM\Column(length: 64)]
    private string $dernierCondense;

    public function __construct(Journee $journee, Caisse $caisse, ChaineJournal $chaine, int $dernierNumero, string $dernierCondense)
    {
        $this->journee = $journee;
        $this->caisse = $caisse;
        $this->chaine = $chaine;
        $this->dernierNumero = $dernierNumero;
        $this->dernierCondense = $dernierCondense;
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getJournee(): Journee
    {
        return $this->journee;
    }

    public function getCaisse(): Caisse
    {
        return $this->caisse;
    }

    public function getChaine(): ChaineJournal
    {
        return $this->chaine;
    }

    public function getDernierNumero(): int
    {
        return $this->dernierNumero;
    }

    public function getDernierCondense(): string
    {
        return $this->dernierCondense;
    }
}
