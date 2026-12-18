<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Security;

use App\Infrastructure\Security\CoupeePassportListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;

/**
 * Ends the session of Coupée after a refused login, then starts a new login, so that the person can log in with
 * another account (ADR 0034). Without it, Coupée logs the refused account in again at each attempt.
 */
#[Route('/connexion/autre-compte', name: 'login_switch_account', methods: ['POST'])]
#[IsCsrfTokenValid('submit')]
final readonly class SwitchCoupeeAccount
{
    public function __construct(
        #[Autowire(service: 'security.authenticator.oidc_login.discovery.main')]
        private OidcDiscovery $discovery,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $login = $this->urls->generate('login', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
        $idToken = $request->getSession()->remove(CoupeePassportListener::REFUSED_ID_TOKEN);
        if (!\is_string($idToken)) {
            return new RedirectResponse($login);
        }

        try {
            $endSession = $this->discovery->getSecureEndpoint('end_session_endpoint');
        } catch (AuthenticationException) {
            return new RedirectResponse($login);
        }

        return new RedirectResponse($endSession.'?'.http_build_query(
            ['id_token_hint' => $idToken, 'post_logout_redirect_uri' => $login],
            encoding_type: \PHP_QUERY_RFC3986,
        ));
    }
}
