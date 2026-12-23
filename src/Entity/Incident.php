<?php

namespace App\Entity;

use App\Entity\Enum\IncidentSeverity;
use App\Entity\Enum\IncidentStatus;
use App\Repository\IncidentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: IncidentRepository::class)]
#[ORM\Table(name: 'incidents')]
#[ORM\Index(name: 'idx_incident_status_created', columns: ['status', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
class Incident
{
    /** @var Collection<int, Comment> */
    #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'incident', orphanRemoval: true)]
    private Collection $comments;

    /** @var Collection<int, Evidence> */
    #[ORM\OneToMany(targetEntity: Evidence::class, mappedBy: 'incident', orphanRemoval: true)]
    private Collection $evidence;

    /** @var Collection<int, IncidentHistory> */
    #[ORM\OneToMany(targetEntity: IncidentHistory::class, mappedBy: 'incident', orphanRemoval: true)]
    private Collection $history;

    public function __construct(
        #[ORM\Column(length: 180)]
        private string $title,
        #[ORM\Column(type: 'text')]
        private string $description,
        #[ORM\Column(enumType: IncidentSeverity::class, length: 16)]
        private IncidentSeverity $severity,
        #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'incidents')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Category $category,
        #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'createdIncidents')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private User $createdBy,
        #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'assignedIncidents')]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?User $assignee = null,
        #[ORM\Column]
        private \DateTimeImmutable $detectedAt = new \DateTimeImmutable(),
    ) {
        $this->status = IncidentStatus::OPEN;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->comments = new ArrayCollection();
        $this->evidence = new ArrayCollection();
        $this->history = new ArrayCollection();
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: IncidentStatus::class, length: 20)]
    private IncidentStatus $status;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = trim($title);
        $this->touch();

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): self
    {
        $this->description = trim($description);
        $this->touch();

        return $this;
    }

    public function getSeverity(): IncidentSeverity
    {
        return $this->severity;
    }

    public function setSeverity(IncidentSeverity $severity): self
    {
        $this->severity = $severity;
        $this->touch();

        return $this;
    }

    public function getStatus(): IncidentStatus
    {
        return $this->status;
    }

    public function setStatus(IncidentStatus $status): self
    {
        $this->status = $status;
        $this->resolvedAt = in_array($status, [IncidentStatus::RESOLVED, IncidentStatus::CLOSED], true)
            ? new \DateTimeImmutable()
            : null;
        $this->touch();

        return $this;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): self
    {
        $this->category = $category;
        $this->touch();

        return $this;
    }

    public function getCreatedBy(): User
    {
        return $this->createdBy;
    }

    public function getAssignee(): ?User
    {
        return $this->assignee;
    }

    public function setAssignee(?User $assignee): self
    {
        $this->assignee = $assignee;
        $this->touch();

        return $this;
    }

    public function getDetectedAt(): \DateTimeImmutable
    {
        return $this->detectedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    /** @return Collection<int, Comment> */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    /** @return Collection<int, Evidence> */
    public function getEvidence(): Collection
    {
        return $this->evidence;
    }

    /** @return Collection<int, IncidentHistory> */
    public function getHistory(): Collection
    {
        return $this->history;
    }

    #[ORM\PreUpdate]
    public function refreshUpdatedAt(): void
    {
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
