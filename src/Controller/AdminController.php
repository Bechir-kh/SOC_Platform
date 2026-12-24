<?php

namespace App\Controller;

use App\Entity\OnboardingToken;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AdminController extends AbstractController
{
    #[Route('/admin', name: 'app_admin_dashboard', methods: ['GET', 'POST'])]
    #[Route('/admin/onboarding-tokens', name: 'app_admin_onboarding_tokens', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
    ): Response
    {
        $errors = [];
        $expiresIn = '7';
        $plainToken = null;
        $expiresAt = null;
        $search = trim(mb_substr($request->query->getString('q'), 0, 100));

        if ($request->isMethod('POST')) {
            $expiresIn = trim($request->request->getString('expiresIn'));

            if (!$this->isCsrfTokenValid('create-onboarding-token', $request->request->getString('_token'))) {
                $errors[] = 'Your form expired. Please try again.';
            }

            $expiresInDays = filter_var($expiresIn, FILTER_VALIDATE_INT);
            if (false === $expiresInDays || $expiresInDays < 1 || $expiresInDays > 90) {
                $errors[] = 'Choose a token lifetime between 1 and 90 days.';
            }

            if ([] === $errors) {
                $plainToken = bin2hex(random_bytes(24));
                $expiresAt = (new \DateTimeImmutable())->modify(sprintf('+%d days', $expiresInDays));

                $entityManager->persist(new OnboardingToken(
                    hash('sha256', $plainToken),
                    ['ROLE_ANALYST'],
                    $expiresAt,
                ));
                $entityManager->flush();
            }
        }

        $allUsers = $userRepository->findBy([], ['createdAt' => 'DESC']);
        $adminCount = count(array_filter(
            $allUsers,
            static fn (User $user): bool => in_array('ROLE_ADMIN', $user->getRoles(), true),
        ));
        $activeCount = count(array_filter($allUsers, static fn (User $user): bool => $user->isActive()));
        $visibleUsers = array_values(array_filter(
            $allUsers,
            static fn (User $user): bool => '' === $search || false !== mb_stripos($user->getFullName().' '.$user->getEmail(), $search),
        ));

        $response = $this->render('admin/index.html.twig', [
            'errors' => $errors,
            'expiresIn' => $expiresIn,
            'plainToken' => $plainToken,
            'expiresAt' => $expiresAt,
            'users' => $visibleUsers,
            'search' => $search,
            'metrics' => [
                'total' => count($allUsers),
                'active' => $activeCount,
                'disabled' => count($allUsers) - $activeCount,
                'administrators' => $adminCount,
            ],
            'currentUserId' => $this->getUser() instanceof User ? $this->getUser()->getId() : null,
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/admin/users/{id}/edit', name: 'app_admin_user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function editUser(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
    ): Response {
        $user = $userRepository->find($id);
        if (!$user instanceof User) {
            throw $this->createNotFoundException('The account could not be found.');
        }

        $values = [
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'email' => $user->getEmail(),
            'role' => in_array('ROLE_ADMIN', $user->getRoles(), true) ? 'ROLE_ADMIN' : 'ROLE_ANALYST',
        ];
        $errors = [];

        if ($request->isMethod('POST')) {
            foreach (array_keys($values) as $field) {
                $values[$field] = trim($request->request->getString($field));
            }
            $values['email'] = mb_strtolower($values['email']);

            if (!$this->isCsrfTokenValid('edit-account-'.$id, $request->request->getString('_token'))) {
                $errors[] = 'Your form expired. Please try again.';
            }
            if (!preg_match('/^.{1,100}$/us', $values['firstName'])) {
                $errors[] = 'Enter a first name of no more than 100 characters.';
            }
            if (!preg_match('/^.{1,100}$/us', $values['lastName'])) {
                $errors[] = 'Enter a last name of no more than 100 characters.';
            }
            if (strlen($values['email']) > 180 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid email address of no more than 180 characters.';
            } else {
                $existingUser = $userRepository->findOneBy(['email' => $values['email']]);
                if (null !== $existingUser && $existingUser->getId() !== $user->getId()) {
                    $errors[] = 'An account with that email already exists.';
                }
            }
            if (!in_array($values['role'], ['ROLE_ANALYST', 'ROLE_ADMIN'], true)) {
                $errors[] = 'Choose a valid account access level.';
            } elseif (
                'ROLE_ANALYST' === $values['role']
                && in_array('ROLE_ADMIN', $user->getRoles(), true)
                && $this->isLastActiveAdministrator($user, $userRepository)
            ) {
                $errors[] = 'The last active administrator cannot be demoted.';
            } elseif (
                'ROLE_ANALYST' === $values['role']
                && in_array('ROLE_ADMIN', $user->getRoles(), true)
                && $this->isCurrentUser($user)
            ) {
                $errors[] = 'Ask another administrator to change your access level.';
            }

            if ([] === $errors) {
                $user
                    ->setFirstName($values['firstName'])
                    ->setLastName($values['lastName'])
                    ->setEmail($values['email'])
                    ->setRoles([$values['role']]);
                $entityManager->flush();

                $this->addFlash('success', 'Account details updated.');

                return $this->redirectToRoute('app_admin_dashboard', ['_fragment' => 'accounts']);
            }
        }

        return $this->render('admin/user_edit.html.twig', [
            'user' => $user,
            'values' => $values,
            'errors' => $errors,
            'isSelf' => $this->getUser() instanceof User && $this->getUser()->getId() === $user->getId(),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/admin/users/{id}/status', name: 'app_admin_user_status', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function toggleUserStatus(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
    ): Response {
        $user = $userRepository->find($id);
        if (!$user instanceof User) {
            throw $this->createNotFoundException('The account could not be found.');
        }

        if (!$this->isCsrfTokenValid('toggle-account-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');

            return $this->redirectToAdminAccounts($request);
        }
        if ($user->isActive() && $this->isCurrentUser($user)) {
            $this->addFlash('error', 'You cannot disable the account you are currently using.');

            return $this->redirectToAdminAccounts($request);
        }
        if ($user->isActive() && $this->isLastActiveAdministrator($user, $userRepository)) {
            $this->addFlash('error', 'The last active administrator cannot be disabled.');

            return $this->redirectToAdminAccounts($request);
        }

        $user->setActive(!$user->isActive());
        $entityManager->flush();
        $this->addFlash('success', $user->isActive() ? 'Account enabled.' : 'Account disabled.');

        return $this->redirectToAdminAccounts($request);
    }

    #[Route('/admin/users/{id}/delete', name: 'app_admin_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteUser(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
    ): Response {
        $user = $userRepository->find($id);
        if (!$user instanceof User) {
            throw $this->createNotFoundException('The account could not be found.');
        }

        if (!$this->isCsrfTokenValid('delete-account-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');
        } elseif (!$request->request->getBoolean('confirmDelete')) {
            $this->addFlash('error', 'Confirm the permanent deletion before continuing.');
        } elseif ($this->isCurrentUser($user)) {
            $this->addFlash('error', 'You cannot delete the account you are currently using.');
        } elseif ($this->isLastActiveAdministrator($user, $userRepository)) {
            $this->addFlash('error', 'The last active administrator cannot be deleted.');
        } elseif ($userRepository->hasRecordedActivity($user)) {
            $this->addFlash('error', 'This account has incident or audit history and cannot be deleted. Disable it instead.');
        } else {
            $entityManager->remove($user);
            $entityManager->flush();
            $this->addFlash('success', 'Account permanently deleted.');
        }

        return $this->redirectToRoute('app_admin_dashboard', ['_fragment' => 'accounts']);
    }

    private function isCurrentUser(User $user): bool
    {
        return $this->getUser() instanceof User && $this->getUser()->getId() === $user->getId();
    }

    private function isLastActiveAdministrator(User $user, UserRepository $userRepository): bool
    {
        return $user->isActive()
            && in_array('ROLE_ADMIN', $user->getRoles(), true)
            && 1 >= $userRepository->countActiveAdministrators();
    }

    private function redirectToAdminAccounts(Request $request): Response
    {
        $search = trim(mb_substr($request->request->getString('q'), 0, 100));

        return $this->redirectToRoute('app_admin_dashboard', [
            'q' => $search,
            '_fragment' => 'accounts',
        ]);
    }
}
