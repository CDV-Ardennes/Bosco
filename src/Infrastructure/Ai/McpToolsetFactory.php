<?php
declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Domain\Model\User;
use App\Infrastructure\Security\ChatToken;
use Mcp\Client;
use Mcp\Client\Transport\HttpTransport;
use Psr\Http\Client\ClientInterface;
use Symfony\AI\Agent\Bridge\Mcp\ClientToolset;
use Symfony\AI\Agent\Bridge\Mcp\ToolsetInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Connects the chatbot to the MCP server of Bosco on behalf of a user (ADR 0024). Each turn gets its own connection,
 * with a new internal token: the list of tools depends on the rights of the user, so it is never shared between users.
 */
final readonly class McpToolsetFactory
{
    public const string SERVER_NAME = 'bosco';

    public function __construct(
        private ChatToken $chatToken,
        #[Autowire('%env(MCP_INTERNAL_URL)%')]
        private string $url,
        private ClientInterface $httpClient,
    ) {
    }

    public function forUser(User $user): ToolsetInterface
    {
        $transport = new HttpTransport($this->url, ['Authorization' => 'Bearer '.$this->chatToken->issue($user)], $this->httpClient);

        return new ClientToolset(self::SERVER_NAME, Client::builder()->setClientInfo('bosco-chatbot', '1.0.0')->build(), $transport);
    }
}
