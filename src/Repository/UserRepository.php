<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
final class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function countActiveAdministrators(): int
    {
        return count(array_filter(
            $this->findBy(['isActive' => true]),
            static fn (User $user): bool => in_array('ROLE_ADMIN', $user->getRoles(), true),
        ));
    }

    public function hasRecordedActivity(User $user): bool
    {
        $id = $user->getId();
        if (null === $id) {
            return false;
        }

        $activityCount = $this->getEntityManager()->getConnection()->fetchOne(
            <<<'SQL'
                SELECT
                    (SELECT COUNT(*) FROM incidents WHERE created_by_id = :created_by)
                    + (SELECT COUNT(*) FROM incidents WHERE assignee_id = :assignee)
                    + (SELECT COUNT(*) FROM comments WHERE author_id = :comment_author)
                    + (SELECT COUNT(*) FROM evidence WHERE added_by_id = :evidence_author)
                    + (SELECT COUNT(*) FROM incident_history WHERE author_id = :history_author)
            SQL,
            [
                'created_by' => $id,
                'assignee' => $id,
                'comment_author' => $id,
                'evidence_author' => $id,
                'history_author' => $id,
            ],
        );

        return (int) $activityCount > 0;
    }
}
