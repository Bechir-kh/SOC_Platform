<?php

namespace App\Repository;

use App\Entity\IncidentHistory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<IncidentHistory>
 */
final class IncidentHistoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IncidentHistory::class);
    }

    /** @return list<IncidentHistory> */
    public function findRecent(int $limit = 5): array
    {
        return $this->createQueryBuilder('history')
            ->orderBy('history.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
