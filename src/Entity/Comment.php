<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'comments')]
class Comment
{
    public function __construct(
        #[ORM\Column(type: 'text')]
        private string $content,
        #[ORM\ManyToOne(targetEntity: Incident::class, inversedBy: 'comments')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Incident $incident,
        #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'comments')]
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

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): self
    {
        $this->content = trim($content);

        return $this;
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
