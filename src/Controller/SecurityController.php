<?php

namespace App\Controller;

use App\Entity\OnboardingToken;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'has_error' => null !== $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $users,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $values = [
            'firstName' => '',
            'lastName' => '',
            'email' => '',
            'inviteToken' => '',
        ];
        $errors = [];

        if ($request->isMethod('POST')) {
            foreach (array_keys($values) as $field) {
                $values[$field] = trim($request->request->getString($field));
            }

            $password = $request->request->getString('password');
            $passwordConfirmation = $request->request->getString('passwordConfirmation');
            $email = strtolower($values['email']);
            $values['email'] = $email;

            if (!$this->isCsrfTokenValid('register', $request->request->getString('_token'))) {
                $errors[] = 'Your form expired. Please try again.';
            }
            if (!preg_match('/^.{1,100}$/us', $values['firstName'])) {
                $errors[] = 'Enter a first name of no more than 100 characters.';
            }
            if (!preg_match('/^.{1,100}$/us', $values['lastName'])) {
                $errors[] = 'Enter a last name of no more than 100 characters.';
            }
            if (strlen($email) > 180 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid email address.';
            } elseif (null !== $users->findOneBy(['email' => $email])) {
                $errors[] = 'An account with that email already exists.';
            }
            if (strlen($password) < 12 || strlen($password) > 4096) {
                $errors[] = 'Use a password between 12 and 4096 characters.';
            } elseif ($password !== $passwordConfirmation) {
                $errors[] = 'The passwords do not match.';
            }
            if ('' === $values['inviteToken'] || strlen($values['inviteToken']) > 128) {
                $errors[] = 'Enter a valid onboarding token.';
            }

            if ([] === $errors) {
                $connection = $entityManager->getConnection();
                $connection->beginTransaction();

                try {
                    $tokenQuery = $entityManager->createQuery(
                        'SELECT token FROM App\Entity\OnboardingToken token WHERE token.tokenHash = :tokenHash'
                    )->setParameter('tokenHash', hash('sha256', strtolower($values['inviteToken'])));

                    if (!$connection->getDatabasePlatform() instanceof SQLitePlatform) {
                        $tokenQuery->setLockMode(LockMode::PESSIMISTIC_WRITE);
                    }

                    /** @var OnboardingToken|null $onboardingToken */
                    $onboardingToken = $tokenQuery->getOneOrNullResult();

                    if (null === $onboardingToken || !$onboardingToken->isUsableAt(new \DateTimeImmutable())) {
                        $connection->rollBack();
                        $errors[] = 'That onboarding token is invalid, expired, or already used.';
                    } else {
                        $roles = array_values(array_intersect($onboardingToken->getRoles(), ['ROLE_ANALYST', 'ROLE_USER']));

                        if ([] === $roles) {
                            $connection->rollBack();
                            $errors[] = 'That onboarding token cannot create an administrator account.';
                        } else {
                            $user = new User($email, '', $values['firstName'], $values['lastName'], $roles);
                            $user->setPassword($passwordHasher->hashPassword($user, $password));
                            $onboardingToken->markUsed();

                            $entityManager->persist($user);
                            $entityManager->flush();
                            $connection->commit();

                            $this->addFlash('success', 'Your account is ready. Sign in to continue.');

                            return $this->redirectToRoute('app_login');
                        }
                    }
                } catch (UniqueConstraintViolationException) {
                    if ($connection->isTransactionActive()) {
                        $connection->rollBack();
                    }

                    $errors[] = 'An account with that email already exists.';
                }
            }
        }

        return $this->render('security/register.html.twig', [
            'values' => $values,
            'errors' => $errors,
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): Response
    {
        return $this->redirectToRoute('app_login');
    }
}
