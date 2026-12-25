<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Evidence;
use App\Entity\Enum\IncidentSeverity;
use App\Entity\Enum\IncidentStatus;
use App\Entity\Incident;
use App\Entity\IncidentHistory;
use App\Entity\User;
use App\Repository\IncidentHistoryRepository;
use App\Repository\IncidentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\UnicodeString;

#[AsController]
final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    #[Route('/soc', name: 'app_soc_home', methods: ['GET'])]
    public function index(
        Request $request,
        IncidentRepository $incidents,
        IncidentHistoryRepository $history,
        EntityManagerInterface $entityManager,
    ): Response
    {
        if ('/' === $request->getPathInfo() && $this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_admin_dashboard');
        }

        $now = new \DateTimeImmutable();
        $activityRange = $request->query->getString('activityRange');
        if (!in_array($activityRange, ['24h', '7d', '30d'], true)) {
            $activityRange = '24h';
        }
        $bucketCount = match ($activityRange) {
            '7d' => 7,
            '30d' => 30,
            default => 24,
        };
        $chartStart = '24h' === $activityRange
            ? $now->setTime((int) $now->format('G'), 0)->modify('-23 hours')
            : $now->setTime(0, 0)->modify(sprintf('-%d days', $bucketCount - 1));
        $activityBuckets = array_fill(0, $bucketCount, ['detected' => 0, 'resolved' => 0]);

        foreach ($incidents->findActivitySince($chartStart) as $incident) {
            $createdAt = $incident->getCreatedAt();
            if ($createdAt >= $chartStart) {
                $bucket = $this->getActivityBucketIndex($createdAt, $chartStart, $activityRange);
                if ($bucket < $bucketCount) {
                    ++$activityBuckets[$bucket]['detected'];
                }
            }

            $resolvedAt = $incident->getResolvedAt();
            if (null !== $resolvedAt && $resolvedAt >= $chartStart) {
                $bucket = $this->getActivityBucketIndex($resolvedAt, $chartStart, $activityRange);
                if ($bucket < $bucketCount) {
                    ++$activityBuckets[$bucket]['resolved'];
                }
            }
        }

        $maximumBucketActivity = max(
            1,
            ...array_map(static fn (array $bucket): int => max($bucket['detected'], $bucket['resolved']), $activityBuckets),
        );
        $chartActivityTotal = array_sum(array_map(
            static fn (array $bucket): int => $bucket['detected'] + $bucket['resolved'],
            $activityBuckets,
        ));
        $activityBuckets = array_map(
            function (array $bucket, int $index) use ($chartStart, $activityRange, $maximumBucketActivity): array {
                $date = '24h' === $activityRange
                    ? $chartStart->modify(sprintf('+%d hours', $index))
                    : $chartStart->modify(sprintf('+%d days', $index));

                return [
                    'label' => $date->format('24h' === $activityRange ? 'H:i' : 'M j'),
                    'detected' => $bucket['detected'],
                    'resolved' => $bucket['resolved'],
                    'detectedPercent' => (int) round($bucket['detected'] / $maximumBucketActivity * 100),
                    'resolvedPercent' => (int) round($bucket['resolved'] / $maximumBucketActivity * 100),
                ];
            },
            $activityBuckets,
            array_keys($activityBuckets),
        );
        $axisIndexes = match ($activityRange) {
            '7d' => [0, 1, 3, 5, 6],
            '30d' => [0, 7, 14, 21, 29],
            default => [0, 6, 12, 18, 23],
        };
        $chartAxis = array_map(
            static fn (int $index): string => $activityBuckets[$index]['label'],
            $axisIndexes,
        );
        $rangeLabel = match ($activityRange) {
            '7d' => 'the last 7 days',
            '30d' => 'the last 30 days',
            default => 'the last 24 hours',
        };

        $recentIncidents = array_map(
            static function (Incident $incident): array {
                $assignee = $incident->getAssignee();
                $initials = null === $assignee
                    ? '—'
                    : (new UnicodeString($assignee->getFirstName()))->first()->upper().(new UnicodeString($assignee->getLastName()))->first()->upper();

                return [
                    'id' => sprintf('INC-%04d', $incident->getId()),
                    'entityId' => $incident->getId(),
                    'title' => $incident->getTitle(),
                    'category' => $incident->getCategory()->getName(),
                    'severity' => ucfirst(strtolower($incident->getSeverity()->value)),
                    'status' => ucfirst(strtolower($incident->getStatus()->value)),
                    'assignee' => $assignee?->getFullName() ?? 'Unassigned',
                    'initials' => (string) $initials,
                    'time' => $incident->getCreatedAt()->format('M j, H:i'),
                ];
            },
            $incidents->findRecent(),
        );

        $recentActivity = array_map(
            static fn (IncidentHistory $entry): array => [
                'actor' => $entry->getAuthor()->getFullName(),
                'action' => strtolower($entry->getAction()),
                'incidentId' => sprintf('INC-%04d', $entry->getIncident()->getId()),
                'title' => $entry->getIncident()->getTitle(),
                'time' => $entry->getCreatedAt()->format('M j, H:i'),
            ],
            $history->findRecent(),
        );

        return $this->render('dashboard/index.html.twig', [
            'incidents' => $recentIncidents,
            'categories' => $entityManager->getRepository(Category::class)->findBy([], ['name' => 'ASC']),
            'activity' => $recentActivity,
            'chart' => [
                'buckets' => $activityBuckets,
                'axis' => $chartAxis,
                'total' => $chartActivityTotal,
                'range' => $activityRange,
                'rangeLabel' => $rangeLabel,
            ],
            'metrics' => [
                'active' => $incidents->countActive(),
                'critical' => $incidents->countCritical(),
                'investigating' => $incidents->countByStatus(IncidentStatus::INVESTIGATING),
                'resolvedToday' => $incidents->countResolvedSince(new \DateTimeImmutable('today')),
                'total' => $incidents->count([]),
                'evidence' => $entityManager->getRepository(Evidence::class)->count([]),
                'comments' => $entityManager->getRepository(Comment::class)->count([]),
                'severity' => [
                    'critical' => $incidents->countBySeverity(IncidentSeverity::CRITICAL),
                    'high' => $incidents->countBySeverity(IncidentSeverity::HIGH),
                    'medium' => $incidents->countBySeverity(IncidentSeverity::MEDIUM),
                    'low' => $incidents->countBySeverity(IncidentSeverity::LOW),
                ],
            ],
        ]);
    }

    private function getActivityBucketIndex(
        \DateTimeImmutable $eventAt,
        \DateTimeImmutable $chartStart,
        string $activityRange,
    ): int {
        if ('24h' === $activityRange) {
            return (int) floor(($eventAt->getTimestamp() - $chartStart->getTimestamp()) / 3600);
        }

        return $chartStart->diff($eventAt->setTime(0, 0))->days;
    }
}
