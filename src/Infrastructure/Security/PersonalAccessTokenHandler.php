<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\PersonalAccessToken;
use App\Domain\Repository\PersonalAccessTokenRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Authenticates the requests of the MCP firewall with a personal access token (ADR 0021). The user is the owner of
 * the token, so the tools act in the association of the token.
 */
final readonly class PersonalAccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private PersonalAccessTokenRepository $personalAccessTokenRepository,
        private ClockInterface $clock,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->personalAccessTokenRepository->findByHash(PersonalAccessToken::hash($accessToken));
        $now = $this->clock->now();
        if (null === $token || !$token->isActive($now) || (string) $token->user->association?->id !== (string) $token->association->id) {
            throw new BadCredentialsException('Invalid personal access token.');
        }

        $this->personalAccessTokenRepository->markUsed($token->id, $now);
        $user = $token->user;

        return new UserBadge($user->getUserIdentifier(), static fn () => $user);
    }
}
