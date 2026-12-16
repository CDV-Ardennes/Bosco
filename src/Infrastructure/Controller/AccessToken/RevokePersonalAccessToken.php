<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\AccessToken;

use App\Application\AccessToken\RevokePersonalAccessToken as RevokePersonalAccessTokenUseCase;
use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\AssociationVoter;
use App\Infrastructure\Security\PersonalAccessTokenVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/jetons/{id}/revoquer',
    name: 'access_token_revoke',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class RevokePersonalAccessToken
{
    public function __construct(
        private Flash $flash,
        private RevokePersonalAccessTokenUseCase $revokePersonalAccessToken,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, PersonalAccessToken $token): Response
    {
        if (!$this->authorizationChecker->isGranted(PersonalAccessTokenVoter::REVOKE, $token)) {
            throw new AccessDeniedException();
        }

        if ($token->isRevoked()) {
            $this->flash->error('access_token.flash.already_revoked');
        } else {
            ($this->revokePersonalAccessToken)($association->id, $token->id);
            $this->flash->success('access_token.flash.revoked');
        }

        return new RedirectResponse(
            $this->urls->generate('access_token_index', ['slug' => $association->slug->value]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
