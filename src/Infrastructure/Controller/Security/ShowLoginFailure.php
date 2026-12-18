<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Security;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Twig\Environment;

/**
 * The page after a failed login with Coupée (ADR 0034). Bosco's own reasons get their message. Any other error of the
 * flow (an expired state, a refusal of Coupée...) gets a generic one, because its text is meant for developers.
 */
#[Route('/connexion/echec', name: 'login_failed', methods: ['GET'])]
final readonly class ShowLoginFailure
{
    public function __construct(
        private AuthenticationUtils $authenticationUtils,
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        $error = $this->authenticationUtils->getLastAuthenticationError();

        return new Response($this->twig->render('security/login_failed.html.twig', [
            'reason' => $error instanceof CustomUserMessageAuthenticationException ? $error->getMessageKey() : 'login_failed.generic',
        ]));
    }
}
