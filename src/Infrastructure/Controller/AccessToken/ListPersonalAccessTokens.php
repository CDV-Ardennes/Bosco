<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\AccessToken;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Infrastructure\Security\AssociationVoter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The personal access tokens of the member. An admin also sees the tokens of every member of the association
 * (ADR 0021).
 */
#[Route('/{slug}/jetons', name: 'access_token_index', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ListPersonalAccessTokens
{
    public function __construct(
        private PersonalAccessTokenRepository $personalAccessTokenRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private ClockInterface $clock,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, #[CurrentUser] User $user): Response
    {
        $isAdmin = $this->authorizationChecker->isGranted(AssociationVoter::ADMIN, $association);

        return new Response($this->twig->render('access_token/index.html.twig', [
            'association' => $association,
            'tokens' => $this->personalAccessTokenRepository->listByUser($association->id, $user->id),
            'association_tokens' => $isAdmin ? $this->personalAccessTokenRepository->listByAssociation($association->id) : null,
            'now' => $this->clock->now(),
        ]));
    }
}
