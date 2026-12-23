<?php

namespace App\Repository;

use App\Entity\Enum\IncidentSeverity;
use App\Entity\Enum\IncidentStatus;
use App\Entity\Incident;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Incident>
 */
final class IncidentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Incident::class);
    }

    /** @return list<Incident> */
    public function findRecent(int $limit = 5): array
    {
        return $this->createQueryBuilder('incident')
            ->orderBy('incident.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return list<Incident> */
    public function findActivitySince(\DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('incident')
            ->where('incident.createdAt >= :since OR incident.resolvedAt >= :since')
            ->setParameter('since', $since)
            ->orderBy('incident.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countActive(): int
    {
        return (int) $this->createQueryBuilder('incident')
            ->select('COUNT(incident.id)')
            ->where('incident.status IN (:statuses)')
            ->setParameter('statuses', [IncidentStatus::OPEN->value, IncidentStatus::INVESTIGATING->value])
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countCritical(): int
    {
        return (int) $this->createQueryBuilder('incident')
            ->select('COUNT(incident.id)')
            ->where('incident.severity = :severity')
            ->andWhere('incident.status IN (:statuses)')
            ->setParameter('severity', 'CRITICAL')
            ->setParameter('statuses', [IncidentStatus::OPEN->value, IncidentStatus::INVESTIGATING->value])
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countByStatus(IncidentStatus $status): int
    {
        return (int) $this->createQueryBuilder('incident')
            ->select('COUNT(incident.id)')
            ->where('incident.status = :status')
            ->setParameter('status', $status->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countBySeverity(IncidentSeverity $severity): int
    {
        return (int) $this->createQueryBuilder('incident')
            ->select('COUNT(incident.id)')
            ->where('incident.severity = :severity')
            ->andWhere('incident.status IN (:statuses)')
            ->setParameter('severity', $severity->value)
            ->setParameter('statuses', [IncidentStatus::OPEN->value, IncidentStatus::INVESTIGATING->value])
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countResolvedSince(\DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('incident')
            ->select('COUNT(incident.id)')
            ->where('incident.status = :status')
            ->andWhere('incident.resolvedAt >= :since')
            ->setParameter('status', IncidentStatus::RESOLVED->value)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
