<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Security;

use App\Domain\Model\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Starts the login with Coupée, the SSO of the CDV Ardennes (ADR 0034). A logged-in user goes to their dashboard.
 */
#[Route('/login', name: 'login', methods: ['GET'])]
final readonly class Login
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(#[CurrentUser] ?User $user): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate(null === $user ? '_oidc_login_start_main' : 'dashboard'));
    }
}
