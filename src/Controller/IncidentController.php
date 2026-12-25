<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Evidence;
use App\Entity\Enum\EvidenceType;
use App\Entity\Enum\IncidentSeverity;
use App\Entity\Enum\IncidentStatus;
use App\Entity\Incident;
use App\Entity\IncidentHistory;
use App\Entity\User;
use App\Repository\IncidentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class IncidentController extends AbstractController
{
    private const PAGE_SIZE = 20;

    #[Route('/incidents', name: 'app_incident_index', methods: ['GET'])]
    public function index(
        Request $request,
        IncidentRepository $incidents,
        EntityManagerInterface $entityManager,
    ): Response {
        $search = trim(mb_substr($request->query->getString('q'), 0, 120));
        $statusValue = $request->query->getString('status');
        $severityValue = $request->query->getString('severity');
        $categoryValue = $request->query->getString('category');
        $assigneeValue = $request->query->getString('assignee');
        $fromValue = $request->query->getString('from');
        $toValue = $request->query->getString('to');
        $errors = [];

        $status = '' === $statusValue ? null : IncidentStatus::tryFrom($statusValue);
        if ('' !== $statusValue && null === $status) {
            $errors[] = 'Choose a valid incident status.';
        }

        $severity = '' === $severityValue ? null : IncidentSeverity::tryFrom($severityValue);
        if ('' !== $severityValue && null === $severity) {
            $errors[] = 'Choose a valid severity.';
        }

        $categoryId = null;
        if ('' !== $categoryValue) {
            $validatedCategoryId = filter_var($categoryValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (false === $validatedCategoryId || null === $entityManager->find(Category::class, $validatedCategoryId)) {
                $errors[] = 'Choose a valid category.';
            } else {
                $categoryId = $validatedCategoryId;
            }
        }

        $users = $entityManager->getRepository(User::class)->findBy([], ['lastName' => 'ASC', 'firstName' => 'ASC']);
        $analysts = array_values(array_filter(
            $users,
            static fn (User $user): bool => in_array('ROLE_ANALYST', $user->getRoles(), true),
        ));
        $assigneeId = null;
        if ('' !== $assigneeValue) {
            $validatedAssigneeId = filter_var($assigneeValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $analystIds = array_map(static fn (User $analyst): ?int => $analyst->getId(), $analysts);
            if (false === $validatedAssigneeId || !in_array($validatedAssigneeId, $analystIds, true)) {
                $errors[] = 'Choose a valid analyst.';
            } else {
                $assigneeId = $validatedAssigneeId;
            }
        }

        $detectedFrom = $this->parseDateFilter($fromValue, 'start', $errors);
        $detectedTo = $this->parseDateFilter($toValue, 'end', $errors);
        if (null !== $detectedFrom && null !== $detectedTo && $detectedTo < $detectedFrom) {
            $errors[] = 'The end date must be on or after the start date.';
            $detectedFrom = null;
            $detectedTo = null;
        }

        $filters = [
            'search' => $search,
            'status' => $status,
            'severity' => $severity,
            'categoryId' => $categoryId,
            'assigneeId' => $assigneeId,
            'detectedFrom' => $detectedFrom,
            'detectedBefore' => null === $detectedTo ? null : $detectedTo->modify('+1 day'),
        ];
        $total = $incidents->countFiltered($filters);
        $pageCount = max(1, (int) ceil($total / self::PAGE_SIZE));
        $requestedPage = filter_var($request->query->getString('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = min(false === $requestedPage ? 1 : $requestedPage, $pageCount);

        $response = $this->render('incidents/index.html.twig', [
            'incidents' => $incidents->findFiltered($filters, $page, self::PAGE_SIZE),
            'categories' => $entityManager->getRepository(Category::class)->findBy([], ['name' => 'ASC']),
            'analysts' => $analysts,
            'statuses' => IncidentStatus::cases(),
            'severities' => IncidentSeverity::cases(),
            'filters' => [
                'q' => $search,
                'status' => $status?->value ?? '',
                'severity' => $severity?->value ?? '',
                'category' => null === $categoryId ? '' : (string) $categoryId,
                'assignee' => null === $assigneeId ? '' : (string) $assigneeId,
                'from' => $fromValue,
                'to' => $toValue,
            ],
            'errors' => $errors,
            'total' => $total,
            'page' => $page,
            'pageCount' => $pageCount,
            'pageSize' => self::PAGE_SIZE,
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/incidents/{id}', name: 'app_incident_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, EntityManagerInterface $entityManager): Response
    {
        $incident = $this->findIncident($id, $entityManager);

        $response = $this->render('incidents/show.html.twig', [
            'incident' => $incident,
            'analysts' => $this->findAssignableAnalysts($entityManager, $incident->getAssignee()),
            'currentAssigneeAssignable' => null === $incident->getAssignee()
                || ($incident->getAssignee()->isActive() && in_array('ROLE_ANALYST', $incident->getAssignee()->getRoles(), true)),
            'nextStatus' => $incident->getNextStatus(),
            'categories' => $entityManager->getRepository(Category::class)->findBy([], ['name' => 'ASC']),
            'evidenceTypes' => EvidenceType::cases(),
            'severities' => IncidentSeverity::cases(),
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/incidents/{id}/update', name: 'app_incident_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ANALYST');
        $incident = $this->findIncident($id, $entityManager);
        if (IncidentStatus::CLOSED === $incident->getStatus()) {
            $this->addFlash('error', 'Closed incidents are read-only.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        if (!$this->isCsrfTokenValid('update-incident-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $title = trim($request->request->getString('title'));
        $description = trim($request->request->getString('description'));
        $categoryId = filter_var($request->request->getString('category'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $category = false === $categoryId ? null : $entityManager->find(Category::class, $categoryId);
        $severity = IncidentSeverity::tryFrom($request->request->getString('severity'));
        $assigneeValue = $request->request->getString('assignee');

        if ('' === $title || mb_strlen($title) > 180 || '' === $description || mb_strlen($description) > 10000 || !$category instanceof Category || null === $severity) {
            $this->addFlash('error', 'Enter a title, description, valid category, and valid severity.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $assignee = null;
        if ('' !== $assigneeValue) {
            $assigneeId = filter_var($assigneeValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $assignee = false === $assigneeId ? null : $entityManager->find(User::class, $assigneeId);
            $isCurrentAssignee = $assignee instanceof User && $assignee === $incident->getAssignee();
            if (!$assignee instanceof User
                || (!$isCurrentAssignee && (!$assignee->isActive() || !in_array('ROLE_ANALYST', $assignee->getRoles(), true)))
            ) {
                $this->addFlash('error', 'Choose an active analyst or leave the incident unassigned.');

                return $this->redirectToRoute('app_incident_show', ['id' => $id]);
            }
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if ($incident->getTitle() !== $title) {
            $oldTitle = $incident->getTitle();
            $incident->setTitle($title);
            $this->recordChange($entityManager, $incident, $user, 'TITLE_CHANGED', $oldTitle, $title);
        }
        if ($incident->getDescription() !== $description) {
            $oldDescription = $incident->getDescription();
            $incident->setDescription($description);
            $this->recordChange($entityManager, $incident, $user, 'DESCRIPTION_CHANGED', $oldDescription, $description);
        }
        if ($incident->getCategory() !== $category) {
            $oldCategory = $incident->getCategory()->getName();
            $incident->setCategory($category);
            $this->recordChange($entityManager, $incident, $user, 'CATEGORY_CHANGED', $oldCategory, $category->getName());
        }
        if ($incident->getSeverity() !== $severity) {
            $oldSeverity = $incident->getSeverity()->value;
            $incident->setSeverity($severity);
            $this->recordChange($entityManager, $incident, $user, 'SEVERITY_CHANGED', $oldSeverity, $severity->value);
        }
        if ($incident->getAssignee() !== $assignee) {
            $oldAssignee = $incident->getAssignee()?->getFullName() ?? 'Unassigned';
            $incident->setAssignee($assignee);
            $newAssignee = $assignee?->getFullName() ?? 'Unassigned';
            $this->recordChange($entityManager, $incident, $user, 'ASSIGNEE_CHANGED', $oldAssignee, $newAssignee);
        }

        $entityManager->flush();
        $this->addFlash('success', 'Incident details updated.');

        return $this->redirectToRoute('app_incident_show', ['id' => $id]);
    }

    #[Route('/incidents/{id}/comments', name: 'app_incident_add_comment', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addComment(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ANALYST');
        $incident = $this->findIncident($id, $entityManager);
        if (IncidentStatus::CLOSED === $incident->getStatus()) {
            $this->addFlash('error', 'Closed incidents are read-only.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        if (!$this->isCsrfTokenValid('add-comment-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $content = trim($request->request->getString('content'));
        if ('' === $content || mb_strlen($content) > 5000) {
            $this->addFlash('error', 'Enter an investigation note of no more than 5,000 characters.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $author = $this->getUser();
        if (!$author instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $entityManager->persist(new Comment($content, $incident, $author));
        $this->recordChange(
            $entityManager,
            $incident,
            $author,
            'COMMENT_ADDED',
            null,
            $this->auditPreview($content),
        );
        $entityManager->flush();
        $this->addFlash('success', 'Investigation note added.');

        return $this->redirectToRoute('app_incident_show', ['id' => $id]);
    }

    #[Route('/incidents/{id}/evidence', name: 'app_incident_add_evidence', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addEvidence(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ANALYST');
        $incident = $this->findIncident($id, $entityManager);
        if (IncidentStatus::CLOSED === $incident->getStatus()) {
            $this->addFlash('error', 'Closed incidents are read-only.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        if (!$this->isCsrfTokenValid('add-evidence-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $type = EvidenceType::tryFrom($request->request->getString('type'));
        $value = trim($request->request->getString('value'));
        $description = trim($request->request->getString('description'));
        if (null === $type || '' === $value || mb_strlen($value) > 4000 || mb_strlen($description) > 2000) {
            $this->addFlash('error', 'Choose an evidence type and enter a value and optional description within the character limits.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $author = $this->getUser();
        if (!$author instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $entityManager->persist(new Evidence(
            $type,
            $value,
            '' === $description ? null : $description,
            $incident,
            $author,
        ));
        $this->recordChange(
            $entityManager,
            $incident,
            $author,
            'EVIDENCE_ADDED',
            null,
            sprintf('%s: %s', $type->value, $this->auditPreview($value)),
        );
        $entityManager->flush();
        $this->addFlash('success', 'Evidence added to the incident.');

        return $this->redirectToRoute('app_incident_show', ['id' => $id]);
    }

    #[Route('/incidents/{id}/status', name: 'app_incident_change_status', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function changeStatus(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ANALYST');
        $incident = $this->findIncident($id, $entityManager);
        $nextStatus = $incident->getNextStatus();

        if (!$this->isCsrfTokenValid('change-status-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $requestedStatus = IncidentStatus::tryFrom($request->request->getString('status'));
        if (null === $nextStatus || $requestedStatus !== $nextStatus) {
            $this->addFlash('error', 'That status transition is not allowed.');

            return $this->redirectToRoute('app_incident_show', ['id' => $id]);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $oldStatus = $incident->getStatus();
        $incident->setStatus($nextStatus);
        $this->recordChange($entityManager, $incident, $user, 'STATUS_CHANGED', $oldStatus->value, $nextStatus->value);
        $entityManager->flush();
        $this->addFlash('success', sprintf('Incident status changed to %s.', ucfirst(strtolower($nextStatus->value))));

        return $this->redirectToRoute('app_incident_show', ['id' => $id]);
    }

    #[Route('/incidents', name: 'app_incident_create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ANALYST');

        if (!$this->isCsrfTokenValid('create-incident', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');

            return $this->redirectToRoute('app_home');
        }

        $title = trim($request->request->getString('title'));
        $description = trim($request->request->getString('description'));
        $severity = IncidentSeverity::tryFrom($request->request->getString('severity'));
        $categoryId = filter_var($request->request->getString('category'), FILTER_VALIDATE_INT);

        if ('' === $title || strlen($title) > 180 || '' === $description || strlen($description) > 10000 || null === $severity || false === $categoryId) {
            $this->addFlash('error', 'Enter a title, description, valid severity, and category to create an incident.');

            return $this->redirectToRoute('app_home');
        }

        $category = $entityManager->find(\App\Entity\Category::class, $categoryId);
        $user = $this->getUser();
        if (null === $category || !$user instanceof User) {
            $this->addFlash('error', 'The selected category is unavailable. Please try again.');

            return $this->redirectToRoute('app_home');
        }

        $incident = new Incident($title, $description, $severity, $category, $user);
        $entityManager->persist($incident);
        $entityManager->persist(new IncidentHistory('CREATED', null, 'OPEN', $incident, $user));
        $entityManager->flush();

        $this->addFlash('success', sprintf('Incident INC-%04d was created.', $incident->getId()));

        return $this->redirectToRoute('app_home');
    }

    /**
     * @param list<string> $errors
     */
    private function parseDateFilter(string $value, string $label, array &$errors): ?\DateTimeImmutable
    {
        if ('' === $value) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (false === $date || $date->format('Y-m-d') !== $value) {
            $errors[] = sprintf('Enter a valid %s date.', $label);

            return null;
        }

        return $date;
    }

    private function findIncident(int $id, EntityManagerInterface $entityManager): Incident
    {
        $incident = $entityManager->getRepository(Incident::class)->find($id);
        if (!$incident instanceof Incident) {
            throw $this->createNotFoundException('The incident could not be found.');
        }

        return $incident;
    }

    /**
     * @return list<User>
     */
    private function findAssignableAnalysts(EntityManagerInterface $entityManager, ?User $currentAssignee): array
    {
        $users = $entityManager->getRepository(User::class)->findBy([], ['lastName' => 'ASC', 'firstName' => 'ASC']);

        return array_values(array_filter(
            $users,
            static fn (User $user): bool => $user === $currentAssignee
                || ($user->isActive() && in_array('ROLE_ANALYST', $user->getRoles(), true)),
        ));
    }

    private function recordChange(
        EntityManagerInterface $entityManager,
        Incident $incident,
        User $author,
        string $action,
        ?string $oldValue,
        ?string $newValue,
    ): void {
        $entityManager->persist(new IncidentHistory($action, $oldValue, $newValue, $incident, $author));
    }

    private function auditPreview(string $value): string
    {
        if (mb_strlen($value) <= 240) {
            return $value;
        }

        return mb_substr($value, 0, 240).'...';
    }
}
