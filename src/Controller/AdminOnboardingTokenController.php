<?php

namespace App\Controller;

use App\Entity\OnboardingToken;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AdminOnboardingTokenController extends AbstractController
{
    #[Route('/admin/onboarding-tokens', name: 'app_admin_onboarding_tokens', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        $errors = [];
        $expiresIn = '7';
        $plainToken = null;
        $expiresAt = null;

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

        $response = $this->render('admin/onboarding_tokens.html.twig', [
            'errors' => $errors,
            'expiresIn' => $expiresIn,
            'plainToken' => $plainToken,
            'expiresAt' => $expiresAt,
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
