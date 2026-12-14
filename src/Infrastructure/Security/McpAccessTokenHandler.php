<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * The token handler of the MCP firewall: the prefix of the token chooses between the internal token of the chatbot
 * (ADR 0024) and a personal access token (ADR 0021).
 */
final readonly class McpAccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private PersonalAccessTokenHandler $personalAccessTokenHandler,
        private ChatTokenHandler $chatTokenHandler,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        return ChatToken::supports($accessToken)
            ? $this->chatTokenHandler->getUserBadgeFrom($accessToken)
            : $this->personalAccessTokenHandler->getUserBadgeFrom($accessToken);
    }
}
