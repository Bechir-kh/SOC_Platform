<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(name: 'uniq_user_email', columns: ['email'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** @var Collection<int, Incident> */
    #[ORM\OneToMany(targetEntity: Incident::class, mappedBy: 'assignee')]
    private Collection $assignedIncidents;

    /** @var Collection<int, Incident> */
    #[ORM\OneToMany(targetEntity: Incident::class, mappedBy: 'createdBy')]
    private Collection $createdIncidents;

    /** @var Collection<int, Comment> */
    #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'author')]
    private Collection $comments;

    /** @var Collection<int, Evidence> */
    #[ORM\OneToMany(targetEntity: Evidence::class, mappedBy: 'addedBy')]
    private Collection $evidence;

    /** @var Collection<int, IncidentHistory> */
    #[ORM\OneToMany(targetEntity: IncidentHistory::class, mappedBy: 'author')]
    private Collection $historyEntries;

    public function __construct(
        #[ORM\Column(length: 180, unique: true)]
        private string $email,
        #[ORM\Column(length: 255)]
        private string $password,
        #[ORM\Column(length: 100)]
        private string $firstName,
        #[ORM\Column(length: 100)]
        private string $lastName,
        #[ORM\Column(type: 'json')]
        private array $roles = ['ROLE_ANALYST'],
    ) {
        $this->assignedIncidents = new ArrayCollection();
        $this->createdIncidents = new ArrayCollection();
        $this->comments = new ArrayCollection();
        $this->evidence = new ArrayCollection();
        $this->historyEntries = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function setRoles(array $roles): self
    {
        $this->roles = array_values(array_unique($roles));

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): self
    {
        $this->firstName = trim($firstName);

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): self
    {
        $this->lastName = trim($lastName);

        return $this;
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setActive(bool $isActive): self
    {
        $this->isActive = $isActive;

        return $this;
    }
}
