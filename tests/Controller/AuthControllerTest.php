<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Evidence;
use App\Entity\Incident;
use App\Entity\IncidentHistory;
use App\Entity\OnboardingToken;
use App\Entity\User;
use App\Entity\Enum\IncidentSeverity;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthControllerTest extends WebTestCase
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

    public function testLoginDoesNotRequireAnOnboardingToken(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $user = new User('analyst@example.test', '', 'Alex', 'Morgan');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'correct horse battery staple'));
        $entityManager->persist($user);
        $entityManager->flush();

        $crawler = $client->request('GET', '/login');

        self::assertSelectorExists('input[name="email"]');
        self::assertSelectorExists('input[name="password"]');
        self::assertSelectorNotExists('input[name="inviteToken"]');

        $form = $crawler->selectButton('Sign in')->form([
            'email' => 'analyst@example.test',
            'password' => 'correct horse battery staple',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Security overview');
        self::assertSelectorNotExists('.chart-bars');
        self::assertSelectorTextContains('.chart-empty', 'Activity will appear here');
    }

    public function testRegistrationConsumesAnInviteOnce(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $plainToken = $this->createInviteToken();

        $crawler = $client->request('GET', '/register');
        $client->submit($crawler->selectButton('Create account')->form([
            'firstName' => 'Jordan',
            'lastName' => 'Lee',
            'email' => 'jordan@example.test',
            'inviteToken' => $plainToken,
            'password' => 'correct horse battery staple',
            'passwordConfirmation' => 'correct horse battery staple',
        ]));

        self::assertResponseRedirects('/login');
        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => 'jordan@example.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame(['ROLE_ANALYST', 'ROLE_USER'], $user->getRoles());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'correct horse battery staple'));

        $crawler = $client->request('GET', '/register');
        $client->submit($crawler->selectButton('Create account')->form([
            'firstName' => 'Taylor',
            'lastName' => 'Reed',
            'email' => 'taylor@example.test',
            'inviteToken' => $plainToken,
            'password' => 'correct horse battery staple',
            'passwordConfirmation' => 'correct horse battery staple',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'invalid, expired, or already used');
        self::assertSame(1, $entityManager->getRepository(User::class)->count([]));
    }

    public function testInvalidInviteDoesNotCreateAnAccount(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $crawler = $client->request('GET', '/register');
        $client->submit($crawler->selectButton('Create account')->form([
            'firstName' => 'Sam',
            'lastName' => 'Rivera',
            'email' => 'sam@example.test',
            'inviteToken' => 'not-a-real-token',
            'password' => 'correct horse battery staple',
            'passwordConfirmation' => 'correct horse battery staple',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'invalid, expired, or already used');
        self::assertSame(0, $entityManager->getRepository(User::class)->count([]));
    }

    public function testInviteCannotGrantAdministratorRole(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $adminToken = $this->createInviteToken('+1 day', ['ROLE_ADMIN']);
        $crawler = $client->request('GET', '/register');
        $client->submit($crawler->selectButton('Create account')->form([
            'firstName' => 'Sam',
            'lastName' => 'Rivera',
            'email' => 'sam@example.test',
            'inviteToken' => $adminToken,
            'password' => 'correct horse battery staple',
            'passwordConfirmation' => 'correct horse battery staple',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'cannot create an administrator account');
        self::assertSame(0, $entityManager->getRepository(User::class)->count([]));
    }

    public function testExpiredInviteDoesNotCreateAnAccount(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $expiredToken = $this->createInviteToken('-1 day');
        $crawler = $client->request('GET', '/register');
        $client->submit($crawler->selectButton('Create account')->form([
            'firstName' => 'Sam',
            'lastName' => 'Rivera',
            'email' => 'sam@example.test',
            'inviteToken' => $expiredToken,
            'password' => 'correct horse battery staple',
            'passwordConfirmation' => 'correct horse battery staple',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'invalid, expired, or already used');
        self::assertSame(0, $entityManager->getRepository(User::class)->count([]));
    }

    public function testUnauthenticatedUsersAreRedirectedToLogin(): void
    {
        $client = $this->client;
        $client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testOnlyAnAdministratorCanGenerateAnalystInvites(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = new User('analyst@example.test', '', 'Alex', 'Morgan');
        $analyst->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($analyst, 'correct horse battery staple'));
        $entityManager->persist($analyst);
        $entityManager->flush();
        $this->login($client, 'analyst@example.test');
        $client->request('GET', '/admin/onboarding-tokens');

        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/onboarding-tokens', [
            'expiresIn' => '7',
            '_token' => 'invalid',
        ]);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/users/'.$analyst->getId().'/status', [
            '_token' => 'invalid',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($analyst->isActive());
        self::assertSame(0, $entityManager->getRepository(OnboardingToken::class)->count([]));
    }

    public function testAdministratorCanGenerateOneTimeAnalystInvite(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $entityManager->persist($administrator);
        $entityManager->flush();
        $this->login($client, 'admin@example.test');
        self::assertSelectorExists('a[href="/admin"]');
        $crawler = $client->request('GET', '/admin/onboarding-tokens');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[data-turbo="false"]');

        $form = $crawler->selectButton('Generate analyst invite')->form(['expiresIn' => '3']);
        $client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#generated-token', 'Your analyst invite is ready');
        self::assertSelectorExists('[data-onboarding-token][readonly][autofocus]');
        self::assertSelectorExists('[data-copy-token]');
        $plainToken = (string) $client->getCrawler()->filter('[data-onboarding-token]')->attr('value');
        self::assertMatchesRegularExpression('/\A[a-f0-9]{48}\z/', $plainToken);
        $token = $entityManager->getRepository(OnboardingToken::class)->findOneBy([
            'tokenHash' => hash('sha256', $plainToken),
        ]);
        self::assertInstanceOf(OnboardingToken::class, $token);
        self::assertSame(['ROLE_ANALYST'], $token->getRoles());
        self::assertGreaterThan(new \DateTimeImmutable('+2 days'), $token->getExpiresAt());
        self::assertLessThan(new \DateTimeImmutable('+4 days'), $token->getExpiresAt());
    }

    public function testAdministratorHasSeparateDashboardAndCanEditAccounts(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $analyst = new User('analyst@example.test', '', 'Jordan', 'Lee');
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $entityManager->persist($administrator);
        $entityManager->persist($analyst);
        $entityManager->flush();
        $this->login($client, 'admin@example.test');

        $client->request('GET', '/');
        self::assertResponseRedirects('/admin');
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Admin control center');
        self::assertSelectorTextContains('.admin-user-table', 'analyst@example.test');
        self::assertSelectorExists('form[data-turbo="false"]');

        $crawler = $client->request('GET', '/admin/users/'.$analyst->getId().'/edit');
        $form = $crawler->selectButton('Save changes')->form([
            'firstName' => 'Jordan',
            'lastName' => 'Reed',
            'email' => 'jordan.reed@example.test',
            'role' => 'ROLE_ADMIN',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/admin#accounts');
        $updatedUser = $entityManager->getRepository(User::class)->find($analyst->getId());
        self::assertInstanceOf(User::class, $updatedUser);
        self::assertSame('jordan.reed@example.test', $updatedUser->getEmail());
        self::assertSame('Reed', $updatedUser->getLastName());
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $updatedUser->getRoles());
    }

    public function testDisablingAnAccountBlocksItsExistingSessionAndCanBeReversed(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $analyst = new User('analyst@example.test', '', 'Jordan', 'Lee');
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $entityManager->persist($administrator);
        $entityManager->persist($analyst);
        $entityManager->flush();
        $this->login($client, 'admin@example.test');

        $crawler = $client->request('GET', '/admin');
        $client->submit($crawler->filter('form[action="/admin/users/'.$analyst->getId().'/status"]')->form());
        $disabledUser = $entityManager->getRepository(User::class)->find($analyst->getId());
        self::assertInstanceOf(User::class, $disabledUser);
        self::assertFalse($disabledUser->isActive());

        $client->loginUser($disabledUser);
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'account has been disabled');

        $client->loginUser($administrator);
        $crawler = $client->request('GET', '/admin');
        $client->submit($crawler->filter('form[action="/admin/users/'.$analyst->getId().'/status"]')->form());
        $enabledUser = $entityManager->getRepository(User::class)->find($analyst->getId());
        self::assertInstanceOf(User::class, $enabledUser);
        self::assertTrue($enabledUser->isActive());
    }

    public function testDisabledAccountCannotSignIn(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = new User('analyst@example.test', '', 'Jordan', 'Lee');
        $analyst->setActive(false);
        $analyst->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($analyst, 'correct horse battery staple'));
        $entityManager->persist($analyst);
        $entityManager->flush();

        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Sign in')->form([
            'email' => 'analyst@example.test',
            'password' => 'correct horse battery staple',
        ]));
        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'incorrect');
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testLastActiveAdministratorCannotBeDemoted(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $entityManager->persist($administrator);
        $entityManager->flush();
        $this->login($client, 'admin@example.test');

        $crawler = $client->request('GET', '/admin/users/'.$administrator->getId().'/edit');
        $form = $crawler->selectButton('Save changes')->form([
            'firstName' => 'Alex',
            'lastName' => 'Morgan',
            'email' => 'admin@example.test',
            'role' => 'ROLE_ANALYST',
        ]);
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'last active administrator');
        $unchangedAdministrator = $entityManager->getRepository(User::class)->find($administrator->getId());
        self::assertInstanceOf(User::class, $unchangedAdministrator);
        self::assertContains('ROLE_ADMIN', $unchangedAdministrator->getRoles());
    }

    public function testAdministratorCanDeleteAnAccountWithoutRecordedActivity(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $analyst = new User('analyst@example.test', '', 'Jordan', 'Lee');
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $entityManager->persist($administrator);
        $entityManager->persist($analyst);
        $entityManager->flush();
        $this->login($client, 'admin@example.test');

        $crawler = $client->request('GET', '/admin/users/'.$analyst->getId().'/edit');
        $form = $crawler->filter('form.admin-delete-form')->form(['confirmDelete' => '1']);
        $client->submit($form);

        self::assertResponseRedirects('/admin#accounts');
        self::assertNull($entityManager->getRepository(User::class)->find($analyst->getId()));
    }

    public function testAdministratorCannotDeleteAnAccountWithIncidentHistory(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $analyst = new User('analyst@example.test', '', 'Jordan', 'Lee');
        $category = new Category('Network', 'Network security incidents');
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $entityManager->persist($administrator);
        $entityManager->persist($analyst);
        $entityManager->persist($category);
        $entityManager->flush();
        $entityManager->persist(new Incident('Investigation record', 'Retained account activity.', IncidentSeverity::LOW, $category, $analyst));
        $entityManager->flush();
        $this->login($client, 'admin@example.test');

        $crawler = $client->request('GET', '/admin/users/'.$analyst->getId().'/edit');
        $form = $crawler->filter('form.admin-delete-form')->form(['confirmDelete' => '1']);
        $client->submit($form);

        self::assertResponseRedirects('/admin#accounts');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'incident or audit history');
        self::assertInstanceOf(User::class, $entityManager->getRepository(User::class)->find($analyst->getId()));
    }

    public function testLogoutRequiresAndAcceptsItsCsrfToken(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $user = new User('logout@example.test', '', 'Alex', 'Morgan');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'correct horse battery staple'));
        $entityManager->persist($user);
        $entityManager->flush();

        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Sign in')->form([
            'email' => 'logout@example.test',
            'password' => 'correct horse battery staple',
        ]));
        $client->followRedirect();
        $logoutForm = $client->getCrawler()->filter('form[action="/logout"]')->form();
        $client->submit($logoutForm);

        self::assertResponseRedirects('/login');
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testAuthenticatedAnalystCanCreateAnIncidentAndHistoryEntry(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $user = new User('creator@example.test', '', 'Casey', 'Patel');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'correct horse battery staple'));
        $category = new Category('Network', 'Network security incidents');
        $entityManager->persist($user);
        $entityManager->persist($category);
        $entityManager->flush();

        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Sign in')->form([
            'email' => 'creator@example.test',
            'password' => 'correct horse battery staple',
        ]));
        $client->followRedirect();
        $crawler = $client->getCrawler();

        $form = $crawler->filter('form[data-incident-form]')->form([
            'title' => 'Unexpected outbound transfer',
            'description' => 'A host sent an unusual volume of data to an external address.',
            'severity' => 'HIGH',
            'category' => (string) $category->getId(),
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/');
        $incident = $entityManager->getRepository(Incident::class)->findOneBy(['title' => 'Unexpected outbound transfer']);
        self::assertInstanceOf(Incident::class, $incident);
        self::assertSame('OPEN', $incident->getStatus()->value);
        self::assertSame(1, $entityManager->getRepository(IncidentHistory::class)->count([]));
        self::assertSame(0, $entityManager->getRepository(Comment::class)->count([]));
        self::assertSame(0, $entityManager->getRepository(Evidence::class)->count([]));
        $client->followRedirect();
        self::assertSelectorExists('.chart-bars .chart-bar.detected');
    }

    public function testAdministratorCannotCreateIncidents(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = new User('admin@example.test', '', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $administrator->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($administrator, 'correct horse battery staple'));
        $entityManager->persist($administrator);
        $entityManager->flush();
        $this->login($client, 'admin@example.test');

        $client->request('GET', '/admin');
        self::assertSelectorNotExists('[data-open-modal]');
        $crawler = $client->request('GET', '/soc');
        self::assertSelectorNotExists('[data-open-modal]');
        self::assertSelectorNotExists('[data-incident-form]');
        $client->request('POST', '/incidents', [
            '_token' => 'invalid',
            'title' => 'Administrator-created incident',
            'description' => 'Only analysts can create incidents.',
            'severity' => 'HIGH',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $entityManager->getRepository(Incident::class)->count([]));
    }

    public function testDashboardActivityRangeSelectUpdatesTheChart(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = new User('chart@example.test', '', 'Jordan', 'Lee');
        $analyst->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($analyst, 'correct horse battery staple'));
        $category = new Category('Network', 'Network security incidents');
        $entityManager->persist($analyst);
        $entityManager->persist($category);
        $entityManager->flush();
        $entityManager->persist(new Incident(
            'Recent activity',
            'Incident to populate the chart.',
            IncidentSeverity::MEDIUM,
            $category,
            $analyst,
        ));
        $entityManager->flush();
        $this->login($client, 'chart@example.test');

        $client->request('GET', '/soc?activityRange=7d');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(7, '.chart-bars .chart-hour');
        self::assertSelectorExists('#activity-range option[value="7d"][selected]');
        self::assertSelectorExists('[aria-label*="the last 7 days"]');

        $client->request('GET', '/soc?activityRange=30d');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(30, '.chart-bars .chart-hour');
        self::assertSelectorExists('#activity-range option[value="30d"][selected]');

        $client->request('GET', '/soc?activityRange=invalid');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(24, '.chart-bars .chart-hour');
        self::assertSelectorExists('#activity-range option[value="24h"][selected]');
    }

    private function createInviteToken(string $expiresAt = '+1 day', array $roles = ['ROLE_ANALYST']): string
    {
        $plainToken = bin2hex(random_bytes(24));
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new OnboardingToken(
            hash('sha256', $plainToken),
            $roles,
            new \DateTimeImmutable($expiresAt),
        ));
        $entityManager->flush();

        return $plainToken;
    }

    private function login(KernelBrowser $client, string $email): void
    {
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Sign in')->form([
            'email' => $email,
            'password' => 'correct horse battery staple',
        ]));
        $client->followRedirect();
    }
}
