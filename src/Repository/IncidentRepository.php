<?php

namespace App\Repository;

use App\Entity\Enum\IncidentSeverity;
use App\Entity\Enum\IncidentStatus;
use App\Entity\Incident;
use Doctrine\ORM\QueryBuilder;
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

    /**
     * @param array{
     *     search: string,
     *     status: IncidentStatus|null,
     *     severity: IncidentSeverity|null,
     *     categoryId: int|null,
     *     assigneeId: int|null,
     *     detectedFrom: \DateTimeImmutable|null,
     *     detectedBefore: \DateTimeImmutable|null
     * } $filters
     *
     * @return list<Incident>
     */
    public function findFiltered(array $filters, int $page, int $pageSize): array
    {
        return $this->createFilteredQueryBuilder($filters)
            ->orderBy('incident.detectedAt', 'DESC')
            ->addOrderBy('incident.id', 'DESC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array{
     *     search: string,
     *     status: IncidentStatus|null,
     *     severity: IncidentSeverity|null,
     *     categoryId: int|null,
     *     assigneeId: int|null,
     *     detectedFrom: \DateTimeImmutable|null,
     *     detectedBefore: \DateTimeImmutable|null
     * } $filters
     */
    public function countFiltered(array $filters): int
    {
        return (int) $this->createFilteredQueryBuilder($filters)
            ->select('COUNT(incident.id)')
            ->getQuery()
            ->getSingleScalarResult();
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

    /**
     * @param array{
     *     search: string,
     *     status: IncidentStatus|null,
     *     severity: IncidentSeverity|null,
     *     categoryId: int|null,
     *     assigneeId: int|null,
     *     detectedFrom: \DateTimeImmutable|null,
     *     detectedBefore: \DateTimeImmutable|null
     * } $filters
     */
    private function createFilteredQueryBuilder(array $filters): QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('incident')
            ->innerJoin('incident.category', 'category')
            ->addSelect('category')
            ->leftJoin('incident.assignee', 'assignee')
            ->addSelect('assignee')
            ->innerJoin('incident.createdBy', 'createdBy')
            ->addSelect('createdBy');

        if ('' !== $filters['search']) {
            $queryBuilder
                ->andWhere('(LOWER(incident.title) LIKE :search OR LOWER(incident.description) LIKE :search)')
                ->setParameter('search', '%'.mb_strtolower($filters['search']).'%');
        }
        if (null !== $filters['status']) {
            $queryBuilder->andWhere('incident.status = :status')->setParameter('status', $filters['status']);
        }
        if (null !== $filters['severity']) {
            $queryBuilder->andWhere('incident.severity = :severity')->setParameter('severity', $filters['severity']);
        }
        if (null !== $filters['categoryId']) {
            $queryBuilder->andWhere('category.id = :categoryId')->setParameter('categoryId', $filters['categoryId']);
        }
        if (null !== $filters['assigneeId']) {
            $queryBuilder->andWhere('assignee.id = :assigneeId')->setParameter('assigneeId', $filters['assigneeId']);
        }
        if (null !== $filters['detectedFrom']) {
            $queryBuilder->andWhere('incident.detectedAt >= :detectedFrom')->setParameter('detectedFrom', $filters['detectedFrom']);
        }
        if (null !== $filters['detectedBefore']) {
            $queryBuilder->andWhere('incident.detectedAt < :detectedBefore')->setParameter('detectedBefore', $filters['detectedBefore']);
        }

        return $queryBuilder;
    }
}
