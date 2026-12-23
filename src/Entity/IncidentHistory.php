<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'incident_history')]
#[ORM\Index(name: 'idx_incident_history_created', columns: ['incident_id', 'created_at'])]
class IncidentHistory
{
    public function __construct(
        #[ORM\Column(length: 60)]
        private string $action,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $oldValue,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $newValue,
        #[ORM\ManyToOne(targetEntity: Incident::class, inversedBy: 'history')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Incident $incident,
        #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'historyEntries')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private User $author,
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

    public function getAction(): string
    {
        return $this->action;
    }

    public function getOldValue(): ?string
    {
        return $this->oldValue;
    }

    public function getNewValue(): ?string
    {
        return $this->newValue;
    }

    public function getIncident(): Incident
    {
        return $this->incident;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
