<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Evidence;
use App\Entity\Enum\EvidenceType;
use App\Entity\Enum\IncidentSeverity;
use App\Entity\Enum\IncidentStatus;
use App\Entity\Incident;
use App\Entity\IncidentHistory;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class IncidentBrowsingTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConfiguration()->setUseSchemaEditorApi(true);
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testIncidentFiltersApplyTogetherOnTheServer(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $creator = $this->createUser('creator@example.test', 'Casey', 'Patel');
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $network = new Category('Network', 'Network security incidents');
        $identity = new Category('Identity', 'Identity security incidents');
        $entityManager->persist($creator);
        $entityManager->persist($analyst);
        $entityManager->persist($network);
        $entityManager->persist($identity);
        $entityManager->flush();

        $matching = new Incident(
            'Phishing callback observed',
            'Investigation of a suspicious phishing callback.',
            IncidentSeverity::HIGH,
            $network,
            $creator,
            $analyst,
            new \DateTimeImmutable('2026-12-10 09:30:00'),
        );
        $matching->setStatus(IncidentStatus::INVESTIGATING);
        $notMatching = new Incident(
            'Unrelated identity alert',
            'An unrelated authentication alert.',
            IncidentSeverity::LOW,
            $identity,
            $creator,
            $analyst,
            new \DateTimeImmutable('2026-12-10 10:30:00'),
        );
        $wrongStatus = new Incident(
            'Phishing alert already resolved',
            'A phishing incident with a different status.',
            IncidentSeverity::HIGH,
            $network,
            $creator,
            $analyst,
            new \DateTimeImmutable('2026-12-10 11:30:00'),
        );
        $wrongStatus->setStatus(IncidentStatus::INVESTIGATING);
        $wrongStatus->setStatus(IncidentStatus::RESOLVED);
        $entityManager->persist($matching);
        $entityManager->persist($notMatching);
        $entityManager->persist($wrongStatus);
        $entityManager->flush();
        $client->loginUser($analyst);

        $client->request('GET', '/incidents', [
            'q' => 'PHISHING',
            'status' => 'INVESTIGATING',
            'severity' => 'HIGH',
            'category' => (string) $network->getId(),
            'assignee' => (string) $analyst->getId(),
            'from' => '2026-12-10',
            'to' => '2026-12-10',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.incident-index-table', 'Phishing callback observed');
        self::assertSelectorTextNotContains('.incident-index-table', 'Unrelated identity alert');
        self::assertSelectorTextNotContains('.incident-index-table', 'Phishing alert already resolved');
        self::assertSelectorTextContains('.incident-total-chip', '1 result');
        self::assertSelectorExists('#incident-status option[value="INVESTIGATING"][selected]');
        self::assertSelectorExists('#incident-severity option[value="HIGH"][selected]');
    }

    public function testIncidentListPaginatesWithTwentyRowsAndStableOrdering(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $category = new Category('Network', 'Network security incidents');
        $entityManager->persist($analyst);
        $entityManager->persist($category);

        for ($index = 1; $index <= 21; ++$index) {
            $entityManager->persist(new Incident(
                sprintf('Pagination incident %02d', $index),
                'A test incident for pagination.',
                IncidentSeverity::MEDIUM,
                $category,
                $analyst,
                null,
                new \DateTimeImmutable('2026-12-10 09:30:00'),
            ));
        }
        $entityManager->flush();
        $client->loginUser($analyst);

        $client->request('GET', '/incidents?page=2');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.incident-index-table tbody tr');
        self::assertSelectorTextContains('.incident-index-table', 'Pagination incident 01');
        self::assertSelectorTextNotContains('.incident-index-table', 'Pagination incident 02');
        self::assertSelectorTextContains('.incident-pagination', 'Showing 21–21 of 21 incidents');
        self::assertSelectorExists('a[href*="page=1"]');
    }

    public function testIncidentDetailShowsDescriptionNotesEvidenceAndHistory(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $category = new Category('Network', 'Network security incidents');
        $entityManager->persist($analyst);
        $entityManager->persist($category);
        $entityManager->flush();

        $incident = new Incident(
            'Suspicious outbound traffic',
            'A workstation contacted a known command-and-control endpoint.',
            IncidentSeverity::CRITICAL,
            $category,
            $analyst,
            $analyst,
            new \DateTimeImmutable('2026-12-10 09:30:00'),
        );
        $entityManager->persist($incident);
        $entityManager->persist(new Comment('Isolated the endpoint pending analysis.', $incident, $analyst));
        $entityManager->persist(new Evidence(EvidenceType::IP, '203.0.113.45', 'Remote endpoint', $incident, $analyst));
        $entityManager->persist(new IncidentHistory('CREATED', null, 'OPEN', $incident, $analyst));
        $entityManager->flush();
        $incidentId = $incident->getId();
        $analystId = $analyst->getId();
        $entityManager->clear();
        $analyst = $entityManager->getRepository(User::class)->find($analystId);
        self::assertInstanceOf(User::class, $analyst);
        $client->loginUser($analyst);

        $client->request('GET', '/incidents/'.$incidentId);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Suspicious outbound traffic');
        self::assertSelectorTextContains('.incident-description', 'known command-and-control endpoint');
        self::assertSelectorTextContains('#investigation-notes-heading', '1');
        self::assertSelectorTextContains('.incident-record-list', 'Isolated the endpoint pending analysis.');
        self::assertSelectorTextContains('.incident-evidence-list', '203.0.113.45');
        self::assertSelectorTextContains('.incident-history-panel', 'OPEN');
        self::assertSelectorTextContains('.incident-metadata', 'Jordan Lee');
    }

    public function testAnalystCanEditIncidentAndAuditSeverityAndAssignmentChanges(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $assignee = $this->createUser('assignee@example.test', 'Casey', 'Patel');
        $category = new Category('Network', 'Network security incidents');
        $updatedCategory = new Category('Identity', 'Identity security incidents');
        $entityManager->persist($analyst);
        $entityManager->persist($assignee);
        $entityManager->persist($category);
        $entityManager->persist($updatedCategory);
        $entityManager->flush();

        $incident = new Incident('Original title', 'Original description.', IncidentSeverity::HIGH, $category, $analyst);
        $entityManager->persist($incident);
        $entityManager->flush();
        $client->loginUser($analyst);
        $crawler = $client->request('GET', '/incidents/'.$incident->getId());
        $form = $crawler->filter('#incident-edit-form')->form([
            'title' => 'Updated title',
            'description' => 'Updated description.',
            'category' => (string) $updatedCategory->getId(),
            'severity' => IncidentSeverity::CRITICAL->value,
            'assignee' => (string) $assignee->getId(),
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/incidents/'.$incident->getId());
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Incident details updated.');
        $entityManager->clear();
        $incident = $entityManager->getRepository(Incident::class)->find($incident->getId());
        self::assertInstanceOf(Incident::class, $incident);
        self::assertSame('Updated title', $incident->getTitle());
        self::assertSame('Updated description.', $incident->getDescription());
        self::assertSame($updatedCategory->getId(), $incident->getCategory()->getId());
        self::assertSame(IncidentSeverity::CRITICAL, $incident->getSeverity());
        self::assertSame($assignee->getId(), $incident->getAssignee()?->getId());

        $history = $entityManager->getRepository(IncidentHistory::class)->findBy(['incident' => $incident], ['id' => 'ASC']);
        self::assertCount(5, $history);
        self::assertSame(['TITLE_CHANGED', 'DESCRIPTION_CHANGED', 'CATEGORY_CHANGED', 'SEVERITY_CHANGED', 'ASSIGNEE_CHANGED'], array_map(
            static fn (IncidentHistory $entry): string => $entry->getAction(),
            $history,
        ));
        self::assertSame('Network', $history[2]->getOldValue());
        self::assertSame('Identity', $history[2]->getNewValue());
        self::assertSame('HIGH', $history[3]->getOldValue());
        self::assertSame('CRITICAL', $history[3]->getNewValue());
        self::assertSame('Unassigned', $history[4]->getOldValue());
        self::assertSame('Casey Patel', $history[4]->getNewValue());
    }

    public function testIncidentStatusTransitionsAreSequentialAndClosedIncidentsAreReadOnly(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $category = new Category('Network', 'Network security incidents');
        $entityManager->persist($analyst);
        $entityManager->persist($category);
        $entityManager->flush();

        $incident = new Incident('Lifecycle test', 'Status transitions are recorded.', IncidentSeverity::MEDIUM, $category, $analyst);
        $entityManager->persist($incident);
        $entityManager->flush();
        $client->loginUser($analyst);
        $crawler = $client->request('GET', '/incidents/'.$incident->getId());

        $client->request('POST', '/incidents/'.$incident->getId().'/status', [
            '_token' => $crawler->filter('form.incident-status-form input[name="_token"]')->attr('value'),
            'status' => IncidentStatus::RESOLVED->value,
        ]);
        self::assertResponseRedirects('/incidents/'.$incident->getId());
        $client->followRedirect();
        $entityManager->clear();
        $incident = $entityManager->getRepository(Incident::class)->find($incident->getId());
        self::assertInstanceOf(Incident::class, $incident);
        self::assertSame(IncidentStatus::OPEN, $incident->getStatus());
        self::assertNull($incident->getResolvedAt());
        self::assertSame(0, $entityManager->getRepository(IncidentHistory::class)->count(['incident' => $incident]));

        $updateToken = '';
        foreach ([IncidentStatus::INVESTIGATING, IncidentStatus::RESOLVED, IncidentStatus::CLOSED] as $status) {
            $currentPage = $client->getCrawler();
            $statusToken = $currentPage->filter('form.incident-status-form input[name="_token"]')->attr('value');
            if (IncidentStatus::CLOSED === $status) {
                $updateToken = $currentPage->filter('#incident-edit-form input[name="_token"]')->attr('value');
            }
            $client->request('POST', '/incidents/'.$incident->getId().'/status', [
                '_token' => $statusToken,
                'status' => $status->value,
            ]);
            self::assertResponseRedirects('/incidents/'.$incident->getId());
            $client->followRedirect();
            $entityManager->clear();
            $incident = $entityManager->getRepository(Incident::class)->find($incident->getId());
            self::assertInstanceOf(Incident::class, $incident);
            self::assertSame($status, $incident->getStatus(), 'The detail page showed '.$client->getCrawler()->filter('.status-pill')->first()->text().'.');
        }

        $resolvedAt = $incident->getResolvedAt();
        self::assertNotNull($resolvedAt);
        $statusHistory = $entityManager->getRepository(IncidentHistory::class)->findBy(['incident' => $incident], ['id' => 'ASC']);
        self::assertCount(3, $statusHistory);
        self::assertSame([
            [IncidentStatus::OPEN->value, IncidentStatus::INVESTIGATING->value],
            [IncidentStatus::INVESTIGATING->value, IncidentStatus::RESOLVED->value],
            [IncidentStatus::RESOLVED->value, IncidentStatus::CLOSED->value],
        ], array_map(
            static fn (IncidentHistory $entry): array => [$entry->getOldValue(), $entry->getNewValue()],
            $statusHistory,
        ));

        $client->request('POST', '/incidents/'.$incident->getId().'/update', [
            '_token' => $updateToken,
            'title' => 'Should not change',
            'description' => 'Closed cases are read-only.',
            'category' => (string) $incident->getCategory()->getId(),
            'severity' => IncidentSeverity::CRITICAL->value,
            'assignee' => '',
        ]);
        self::assertResponseRedirects('/incidents/'.$incident->getId());
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Closed incidents are read-only.');
        self::assertSelectorTextContains('.incident-closed-note', 'closed and read-only');
        self::assertSelectorNotExists('#incident-edit-form');
        self::assertSelectorNotExists('form.incident-status-form');
        $entityManager->clear();
        $incident = $entityManager->getRepository(Incident::class)->find($incident->getId());
        self::assertInstanceOf(Incident::class, $incident);
        self::assertSame('Lifecycle test', $incident->getTitle());
        self::assertSame(IncidentSeverity::MEDIUM, $incident->getSeverity());
        self::assertEquals($resolvedAt, $incident->getResolvedAt());
        self::assertCount(3, $entityManager->getRepository(IncidentHistory::class)->findBy(['incident' => $incident]));

        try {
            $incident->setSeverity(IncidentSeverity::CRITICAL);
            self::fail('Closed incidents must reject direct entity changes.');
        } catch (\DomainException) {
            self::assertSame(IncidentStatus::CLOSED, $incident->getStatus());
        }

        $client->request('POST', '/incidents/'.$incident->getId().'/comments', [
            '_token' => 'not-needed-after-close',
            'content' => 'A closed incident must reject notes.',
        ]);
        self::assertResponseRedirects('/incidents/'.$incident->getId());
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Closed incidents are read-only.');
        $client->request('POST', '/incidents/'.$incident->getId().'/evidence', [
            '_token' => 'not-needed-after-close',
            'type' => EvidenceType::IP->value,
            'value' => '203.0.113.99',
        ]);
        self::assertResponseRedirects('/incidents/'.$incident->getId());
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Closed incidents are read-only.');
        self::assertSame(0, $entityManager->getRepository(Comment::class)->count(['incident' => $incident]));
        self::assertSame(0, $entityManager->getRepository(Evidence::class)->count(['incident' => $incident]));
    }

    public function testAnalystCanAddInvestigationNotesAndEvidenceWithAuditEntries(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $category = new Category('Network', 'Network security incidents');
        $entityManager->persist($analyst);
        $entityManager->persist($category);
        $entityManager->flush();
        $incident = new Incident('Evidence workflow', 'Record investigative findings.', IncidentSeverity::HIGH, $category, $analyst);
        $entityManager->persist($incident);
        $entityManager->flush();
        $incidentId = $incident->getId();
        $client->loginUser($analyst);
        $crawler = $client->request('GET', '/incidents/'.$incidentId);
        $commentToken = $crawler->filter('form[action="/incidents/'.$incidentId.'/comments"] input[name="_token"]')->attr('value');
        $evidenceToken = $crawler->filter('form.incident-evidence-form input[name="_token"]')->attr('value');

        $client->request('POST', '/incidents/'.$incidentId.'/comments', [
            '_token' => 'invalid',
            'content' => 'Unauthorized note.',
        ]);
        self::assertResponseRedirects('/incidents/'.$incidentId);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Your form expired.');
        self::assertSame(0, $entityManager->getRepository(Comment::class)->count([]));

        $client->request('POST', '/incidents/'.$incidentId.'/comments', [
            '_token' => $commentToken,
            'content' => 'Isolated the host and reviewed the connection logs.',
        ]);
        self::assertResponseRedirects('/incidents/'.$incidentId);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Investigation note added.');
        self::assertSelectorTextContains('.incident-record-list', 'Isolated the host and reviewed the connection logs.');

        $client->request('POST', '/incidents/'.$incidentId.'/evidence', [
            '_token' => $evidenceToken,
            'type' => 'INVALID',
            'value' => 'not accepted',
        ]);
        self::assertResponseRedirects('/incidents/'.$incidentId);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Choose an evidence type');
        self::assertSame(0, $entityManager->getRepository(Evidence::class)->count([]));

        $client->request('POST', '/incidents/'.$incidentId.'/evidence', [
            '_token' => $evidenceToken,
            'type' => EvidenceType::IP->value,
            'value' => '203.0.113.45',
            'description' => 'Observed outbound endpoint.',
        ]);
        self::assertResponseRedirects('/incidents/'.$incidentId);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Evidence added to the incident.');
        self::assertSelectorTextContains('.incident-evidence-list', '203.0.113.45');
        self::assertSelectorTextContains('.incident-evidence-author', 'Added by Jordan Lee');

        $history = $entityManager->getRepository(IncidentHistory::class)->findBy(['incident' => $incident], ['id' => 'ASC']);
        $comment = $entityManager->getRepository(Comment::class)->findOneBy(['incident' => $incident]);
        $evidence = $entityManager->getRepository(Evidence::class)->findOneBy(['incident' => $incident]);
        self::assertInstanceOf(Comment::class, $comment);
        self::assertInstanceOf(Evidence::class, $evidence);
        self::assertSame($analyst->getId(), $comment->getAuthor()->getId());
        self::assertSame($analyst->getId(), $evidence->getAddedBy()->getId());
        self::assertSame('Observed outbound endpoint.', $evidence->getDescription());
        self::assertSame(['COMMENT_ADDED', 'EVIDENCE_ADDED'], array_map(
            static fn (IncidentHistory $entry): string => $entry->getAction(),
            $history,
        ));
        self::assertSame('Isolated the host and reviewed the connection logs.', $history[0]->getNewValue());
        self::assertSame('IP: 203.0.113.45', $history[1]->getNewValue());
    }

    public function testAdministratorsCannotChangeIncidentWorkflow(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $creator = $this->createUser('creator@example.test', 'Jordan', 'Lee');
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $category = new Category('Network', 'Network security incidents');
        $entityManager->persist($creator);
        $entityManager->persist($administrator);
        $entityManager->persist($category);
        $entityManager->flush();

        $incident = new Incident('Admin workflow guard', 'Only analysts can manage incidents.', IncidentSeverity::LOW, $category, $creator);
        $entityManager->persist($incident);
        $entityManager->flush();
        $client->loginUser($administrator);

        $client->request('GET', '/incidents/'.$incident->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#incident-edit-form');
        self::assertSelectorNotExists('form.incident-status-form');

        $client->request('POST', '/incidents/'.$incident->getId().'/update', [
            'title' => 'Unauthorized edit',
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/incidents/'.$incident->getId().'/status', [
            'status' => IncidentStatus::INVESTIGATING->value,
        ]);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/incidents/'.$incident->getId().'/comments', [
            'content' => 'Only analysts can add notes.',
        ]);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/incidents/'.$incident->getId().'/evidence', [
            'type' => EvidenceType::IP->value,
            'value' => '203.0.113.101',
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnauthenticatedUsersCannotBrowseIncidents(): void
    {
        $client = $this->client;

        $client->request('GET', '/incidents');

        self::assertResponseRedirects('/login');
    }

    private function createUser(string $email, string $firstName, string $lastName): User
    {
        $user = new User($email, '', $firstName, $lastName);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'correct horse battery staple'));

        return $user;
    }
}
