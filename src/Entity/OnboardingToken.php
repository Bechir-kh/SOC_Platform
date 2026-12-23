<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'onboarding_tokens')]
#[ORM\UniqueConstraint(name: 'uniq_onboarding_token_hash', columns: ['token_hash'])]
class OnboardingToken
{
    public function __construct(
        #[ORM\Column(name: 'token_hash', length: 64, unique: true)]
        private string $tokenHash,
        #[ORM\Column(type: 'json')]
        private array $roles,
        #[ORM\Column]
        private \DateTimeImmutable $expiresAt,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $usedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUsedAt(): ?\DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function markUsed(?\DateTimeImmutable $usedAt = null): void
    {
        $this->usedAt = $usedAt ?? new \DateTimeImmutable();
    }

    public function isUsableAt(\DateTimeImmutable $now): bool
    {
        return null === $this->usedAt && $this->expiresAt > $now;
    }
}
