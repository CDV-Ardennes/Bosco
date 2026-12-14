<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Exception\UserException;
use App\Domain\Repository\UserRepository;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Authenticates the MCP requests of a chat turn (ADR 0024). The user must still be a member of the association of the
 * token, so the chatbot gets the same checks as an external client.
 */
final readonly class ChatTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private ChatToken $chatToken,
        private UserRepository $userRepository,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $claims = $this->chatToken->verify($accessToken);
        if (null === $claims) {
            throw new BadCredentialsException('Invalid chat token.');
        }

        [$userId, $associationId] = $claims;
        // A user who left the association, or a super admin, is not found in it.
        try {
            $user = $this->userRepository->get($associationId, $userId);
        } catch (UserException) {
            throw new BadCredentialsException('Invalid chat token.');
        }

        return new UserBadge($user->getUserIdentifier(), static fn () => $user);
    }
}
