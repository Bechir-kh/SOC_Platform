<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\Incident;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CategoryAdminController extends AbstractController
{
    #[Route('/admin/categories', name: 'app_admin_categories', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        $values = ['name' => '', 'description' => ''];
        $errors = [];

        if ($request->isMethod('POST')) {
            $values = $this->readValues($request);
            if (!$this->isCsrfTokenValid('create-category', $request->request->getString('_token'))) {
                $errors[] = 'Your form expired. Please try again.';
            }
            $errors = [...$errors, ...$this->validateValues($values, $entityManager)];

            if ([] === $errors) {
                $entityManager->persist(new Category(
                    $values['name'],
                    '' === $values['description'] ? null : $values['description'],
                ));
                $entityManager->flush();
                $this->addFlash('success', 'Incident category created.');

                return $this->redirectToRoute('app_admin_categories', ['_fragment' => 'category-directory']);
            }
        }

        return $this->renderIndex($entityManager, $values, $errors);
    }

    #[Route('/admin/categories/{id}/edit', name: 'app_admin_category_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $category = $entityManager->find(Category::class, $id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException('The incident category could not be found.');
        }

        $values = [
            'name' => $category->getName(),
            'description' => $category->getDescription() ?? '',
        ];
        $errors = [];

        if ($request->isMethod('POST')) {
            $values = $this->readValues($request);
            if (!$this->isCsrfTokenValid('edit-category-'.$id, $request->request->getString('_token'))) {
                $errors[] = 'Your form expired. Please try again.';
            }
            $errors = [...$errors, ...$this->validateValues($values, $entityManager, $category)];

            if ([] === $errors) {
                $category
                    ->setName($values['name'])
                    ->setDescription('' === $values['description'] ? null : $values['description']);
                $entityManager->flush();
                $this->addFlash('success', 'Incident category updated.');

                return $this->redirectToRoute('app_admin_categories', ['_fragment' => 'category-directory']);
            }
        }

        return $this->render('admin/category_edit.html.twig', [
            'category' => $category,
            'incidentCount' => $entityManager->getRepository(Incident::class)->count(['category' => $category]),
            'values' => $values,
            'errors' => $errors,
            'activeAdminSection' => 'categories',
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/admin/categories/{id}/delete', name: 'app_admin_category_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $category = $entityManager->find(Category::class, $id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException('The incident category could not be found.');
        }

        if (!$this->isCsrfTokenValid('delete-category-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');
        } else {
            $incidentCount = $entityManager->getRepository(Incident::class)->count(['category' => $category]);
            if ($incidentCount > 0) {
                $this->addFlash('error', sprintf(
                    'This category is used by %d incident%s and cannot be deleted.',
                    $incidentCount,
                    1 === $incidentCount ? '' : 's',
                ));
            } else {
                $entityManager->remove($category);
                $entityManager->flush();
                $this->addFlash('success', 'Incident category deleted.');
            }
        }

        return $this->redirectToRoute('app_admin_categories', ['_fragment' => 'category-directory']);
    }

    /**
     * @return array{name: string, description: string}
     */
    private function readValues(Request $request): array
    {
        return [
            'name' => trim($request->request->getString('name')),
            'description' => trim($request->request->getString('description')),
        ];
    }

    /**
     * @param array{name: string, description: string} $values
     *
     * @return list<string>
     */
    private function validateValues(
        array $values,
        EntityManagerInterface $entityManager,
        ?Category $category = null,
    ): array {
        $errors = [];
        if ('' === $values['name'] || mb_strlen($values['name']) > 80) {
            $errors[] = 'Enter a category name of 1 to 80 characters.';
        } elseif ($this->categoryNameExists($entityManager, $values['name'], $category?->getId())) {
            $errors[] = 'A category with that name already exists.';
        }
        if (mb_strlen($values['description']) > 2000) {
            $errors[] = 'Category descriptions must be 2,000 characters or fewer.';
        }

        return $errors;
    }

    private function categoryNameExists(
        EntityManagerInterface $entityManager,
        string $name,
        ?int $excludeId = null,
    ): bool {
        $queryBuilder = $entityManager->createQueryBuilder()
            ->select('COUNT(category.id)')
            ->from(Category::class, 'category')
            ->where('LOWER(category.name) = LOWER(:name)')
            ->setParameter('name', $name);

        if (null !== $excludeId) {
            $queryBuilder
                ->andWhere('category.id != :excludeId')
                ->setParameter('excludeId', $excludeId);
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * @param array{name: string, description: string} $values
     * @param list<string> $errors
     */
    private function renderIndex(
        EntityManagerInterface $entityManager,
        array $values,
        array $errors,
    ): Response {
        $categories = $entityManager->getRepository(Category::class)->findBy([], ['name' => 'ASC']);
        $incidentCounts = [];
        foreach ($categories as $category) {
            $incidentCounts[$category->getId()] = $entityManager->getRepository(Incident::class)->count([
                'category' => $category,
            ]);
        }

        $response = $this->render('admin/categories.html.twig', [
            'categories' => $categories,
            'incidentCounts' => $incidentCounts,
            'values' => $values,
            'errors' => $errors,
            'activeAdminSection' => 'categories',
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
