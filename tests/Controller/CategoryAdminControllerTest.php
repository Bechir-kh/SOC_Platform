<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Incident;
use App\Entity\Enum\IncidentSeverity;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CategoryAdminControllerTest extends WebTestCase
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

    public function testAdministratorCanCreateEditAndDeleteAnUnusedCategory(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = $this->createUser('admin@example.test', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $entityManager->persist($administrator);
        $entityManager->flush();
        $client->loginUser($administrator);

        $crawler = $client->request('GET', '/admin/categories');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[action="/admin/categories"]')->form([
            'name' => 'Network',
            'description' => 'Network security incidents.',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/admin/categories#category-directory');
        $client->followRedirect();
        self::assertSelectorTextContains('.admin-category-table', 'Network');
        $category = $entityManager->getRepository(Category::class)->findOneBy(['name' => 'Network']);
        self::assertInstanceOf(Category::class, $category);
        self::assertSame('Network security incidents.', $category->getDescription());
        $categoryId = $category->getId();

        $crawler = $client->request('GET', '/admin/categories');
        $client->submit($crawler->filter('form[action="/admin/categories"]')->form([
            'name' => 'network',
            'description' => 'Duplicate category.',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'A category with that name already exists.');
        self::assertSame(1, $entityManager->getRepository(Category::class)->count([]));

        $crawler = $client->request('GET', '/admin/categories/'.$categoryId.'/edit');
        $client->submit($crawler->filter(sprintf('form[action="/admin/categories/%d/edit"]', $categoryId))->form([
            'name' => 'Identity',
            'description' => 'Identity and access incidents.',
        ]));
        self::assertResponseRedirects('/admin/categories#category-directory');
        $category = $entityManager->getRepository(Category::class)->find($categoryId);
        self::assertInstanceOf(Category::class, $category);
        self::assertSame('Identity', $category->getName());
        self::assertSame('Identity and access incidents.', $category->getDescription());

        $crawler = $client->request('GET', '/admin/categories');
        $deleteForm = $crawler->filter(sprintf('form[action="/admin/categories/%d/delete"]', $categoryId))->form();
        $client->submit($deleteForm);
        self::assertResponseRedirects('/admin/categories#category-directory');
        self::assertNull($entityManager->getRepository(Category::class)->find($categoryId));
    }

    public function testCategoryUsedByAnIncidentCannotBeDeleted(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $administrator = $this->createUser('admin@example.test', 'Alex', 'Morgan', ['ROLE_ADMIN']);
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $category = new Category('Network', 'Network security incidents.');
        $entityManager->persist($administrator);
        $entityManager->persist($analyst);
        $entityManager->persist($category);
        $entityManager->flush();
        $incident = new Incident('Protected category', 'This incident uses the category.', IncidentSeverity::HIGH, $category, $analyst);
        $entityManager->persist($incident);
        $entityManager->flush();
        $client->loginUser($administrator);

        $crawler = $client->request('GET', '/admin/categories');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.admin-category-table', 'In use');

        $csrfToken = $crawler->filter(sprintf('form[action="/admin/categories/%d/delete"] input[name="_token"]', $category->getId()))->attr('value');
        $client->request('POST', '/admin/categories/'.$category->getId().'/delete', [
            '_token' => $csrfToken,
        ]);
        self::assertResponseRedirects('/admin/categories#category-directory');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'is used by 1 incident and cannot be deleted');
        self::assertInstanceOf(Category::class, $entityManager->getRepository(Category::class)->find($category->getId()));
    }

    public function testOnlyAdministratorsCanManageCategories(): void
    {
        $client = $this->client;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $analyst = $this->createUser('analyst@example.test', 'Jordan', 'Lee');
        $entityManager->persist($analyst);
        $entityManager->flush();
        $client->loginUser($analyst);

        $client->request('GET', '/admin/categories');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/categories', [
            'name' => 'Unauthorized',
            '_token' => 'invalid',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $entityManager->getRepository(Category::class)->count([]));
    }

    private function createUser(
        string $email,
        string $firstName,
        string $lastName,
        array $roles = ['ROLE_ANALYST'],
    ): User {
        $user = new User($email, '', $firstName, $lastName, $roles);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'correct horse battery staple'));

        return $user;
    }
}
