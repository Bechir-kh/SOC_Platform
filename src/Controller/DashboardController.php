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
        $chartStart = $now->setTime((int) $now->format('G'), 0)->modify('-23 hours');
        $hourlyActivity = array_fill(0, 24, ['detected' => 0, 'resolved' => 0]);

        foreach ($incidents->findActivitySince($chartStart) as $incident) {
            $createdAt = $incident->getCreatedAt();
            if ($createdAt >= $chartStart) {
                $hour = (int) floor(($createdAt->getTimestamp() - $chartStart->getTimestamp()) / 3600);
                ++$hourlyActivity[$hour]['detected'];
            }

            $resolvedAt = $incident->getResolvedAt();
            if (null !== $resolvedAt && $resolvedAt >= $chartStart) {
                $hour = (int) floor(($resolvedAt->getTimestamp() - $chartStart->getTimestamp()) / 3600);
                ++$hourlyActivity[$hour]['resolved'];
            }
        }

        $maximumHourlyActivity = max(
            1,
            ...array_map(static fn (array $hour): int => max($hour['detected'], $hour['resolved']), $hourlyActivity),
        );
        $chartActivityTotal = array_sum(array_map(
            static fn (array $hour): int => $hour['detected'] + $hour['resolved'],
            $hourlyActivity,
        ));
        $hourlyActivity = array_map(
            static fn (array $hour, int $index): array => [
                'label' => $chartStart->modify(sprintf('+%d hours', $index))->format('H:i'),
                'detected' => $hour['detected'],
                'resolved' => $hour['resolved'],
                'detectedPercent' => (int) round($hour['detected'] / $maximumHourlyActivity * 100),
                'resolvedPercent' => (int) round($hour['resolved'] / $maximumHourlyActivity * 100),
            ],
            $hourlyActivity,
            array_keys($hourlyActivity),
        );

        $recentIncidents = array_map(
            static function (Incident $incident): array {
                $assignee = $incident->getAssignee();
                $initials = null === $assignee
                    ? '—'
                    : (new UnicodeString($assignee->getFirstName()))->first()->upper().(new UnicodeString($assignee->getLastName()))->first()->upper();

                return [
                    'id' => sprintf('INC-%04d', $incident->getId()),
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
                'hours' => $hourlyActivity,
                'total' => $chartActivityTotal,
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
}
