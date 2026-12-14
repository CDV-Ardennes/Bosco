<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\User;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The internal token of a chat turn (ADR 0024): the worker calls the MCP server on behalf of the user with it, through
 * the Bearer authenticator of the personal access tokens. The token is not stored. It is signed with HMAC-SHA256 and
 * holds the user, the association and the expiry. The user never sees it.
 */
final readonly class ChatToken
{
    public const string PREFIX = 'bosco_chat_';
    public const int LIFETIME = 300;

    public function __construct(
        #[Autowire('%env(CHAT_TOKEN_SECRET)%')]
        #[\SensitiveParameter]
        private string $secret,
        private ClockInterface $clock,
    ) {
    }

    public function issue(User $user): string
    {
        if (null === $user->association) {
            throw new \LogicException('A chat token needs a member of an association.');
        }

        $payload = self::encode(json_encode([
            'u' => (string) $user->id,
            'a' => (string) $user->association->id,
            'e' => $this->clock->now()->getTimestamp() + self::LIFETIME,
        ], \JSON_THROW_ON_ERROR));

        return self::PREFIX.$payload.'.'.$this->sign($payload);
    }

    public static function supports(string $token): bool
    {
        return str_starts_with($token, self::PREFIX);
    }

    /**
     * @return array{UserId, AssociationId}|null null when the token is malformed, forged or expired
     */
    public function verify(#[\SensitiveParameter] string $token): ?array
    {
        if (!self::supports($token)) {
            return null;
        }

        $parts = explode('.', substr($token, \strlen(self::PREFIX)));
        if (2 !== \count($parts) || !hash_equals($this->sign($parts[0]), $parts[1])) {
            return null;
        }

        $claims = json_decode(self::decode($parts[0]), true);
        if (!\is_array($claims) || !\is_string($claims['u'] ?? null) || !\is_string($claims['a'] ?? null) || !\is_int($claims['e'] ?? null)) {
            return null;
        }
        if ($claims['e'] <= $this->clock->now()->getTimestamp()) {
            return null;
        }

        try {
            return [new UserId($claims['u']), new AssociationId($claims['a'])];
        } catch (\Throwable) {
            return null;
        }
    }

    private function sign(string $payload): string
    {
        if ('' === $this->secret) {
            throw new \LogicException('CHAT_TOKEN_SECRET is empty.');
        }

        return self::encode(hash_hmac('sha256', self::PREFIX.$payload, $this->secret, true));
    }

    private static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function decode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }
}
