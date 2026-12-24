<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

final class DisabledUserAccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): ?Response
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User || $user->isActive()) {
            return null;
        }

        $this->tokenStorage->setToken(null);
        if ($request->hasSession()) {
            $session = $request->getSession();
            $session->invalidate();
            $session->getFlashBag()->add('error', 'This account has been disabled. Contact your administrator.');
        }

        return new RedirectResponse($this->urlGenerator->generate('app_login'));
    }
}
