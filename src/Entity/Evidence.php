<?php

namespace App\Entity;

use App\Entity\Enum\EvidenceType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'evidence')]
class Evidence
{
    public function __construct(
        #[ORM\Column(enumType: EvidenceType::class, length: 12)]
        private EvidenceType $type,
        #[ORM\Column(type: 'text')]
        private string $value,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $description,
        #[ORM\ManyToOne(targetEntity: Incident::class, inversedBy: 'evidence')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Incident $incident,
        #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'evidence')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private User $addedBy,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): EvidenceType
    {
        return $this->type;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getIncident(): Incident
    {
        return $this->incident;
    }

    public function getAddedBy(): User
    {
        return $this->addedBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
