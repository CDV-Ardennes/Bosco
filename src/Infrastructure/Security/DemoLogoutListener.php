<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\User;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * A visitor of the demo goes back to the landing page after the logout, not to the login form (ADR 0033). It runs before
 * the DefaultLogoutListener of Symfony (priority 64), which keeps a response that is already set.
 */
#[AsEventListener(priority: 65)]
final readonly class DemoLogoutListener
{
    public function __construct(
        private DemoAssociation $demoAssociation,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof User && $this->demoAssociation->isDemo($user->association)) {
            $event->setResponse(new RedirectResponse($this->urls->generate('landing')));
        }
    }
}
