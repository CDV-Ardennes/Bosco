<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Dashboard;

use App\Domain\Model\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Sends a super admin to the platform dashboard, and a member to the dashboard of their association. It is the link
 * « Mon espace » of the public pages, and the page after the login.
 */
#[Route('/tableau-de-bord', name: 'dashboard', methods: ['GET'])]
final readonly class RedirectToDashboard
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(#[CurrentUser] User $user): RedirectResponse
    {
        if (null === $user->association) {
            return new RedirectResponse($this->urls->generate('admin_dashboard'));
        }

        return new RedirectResponse($this->urls->generate('association_dashboard', ['slug' => $user->association->slug->value]));
    }
}
