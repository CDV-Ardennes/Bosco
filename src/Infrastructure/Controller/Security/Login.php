<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Security;

use App\Domain\Model\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Twig\Environment;

/**
 * Shows the login form. The form_login authenticator of the firewall handles the POST requests (ADR 0011).
 */
#[Route('/login', name: 'login', methods: ['GET', 'POST'])]
final readonly class Login
{
    public function __construct(
        private AuthenticationUtils $authenticationUtils,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(#[CurrentUser] ?User $user): Response
    {
        if (null !== $user) {
            return new RedirectResponse($this->urls->generate('dashboard'));
        }

        return new Response($this->twig->render('security/login.html.twig', [
            'last_username' => $this->authenticationUtils->getLastUsername(),
            'error' => $this->authenticationUtils->getLastAuthenticationError(),
        ]));
    }
}
