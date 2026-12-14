<?php
declare(strict_types=1);

namespace App\Application\AccessToken;

use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;

/**
 * Issues a personal access token to a member, for the MCP server (ADR 0021). The secret has 256 random bits, and a
 * prefix that secret scanners can recognise.
 */
final readonly class IssuePersonalAccessToken
{
    public const string PREFIX = 'bosco_pat_';

    public function __construct(private PersonalAccessTokenRepository $personalAccessTokenRepository)
    {
    }

    public function __invoke(User $user, string $label, ?\DateTimeImmutable $expiresAt): IssuedPersonalAccessToken
    {
        $secret = self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $token = PersonalAccessToken::issue($user, $label, PersonalAccessToken::hash($secret), $expiresAt);
        $this->personalAccessTokenRepository->save($token);

        return new IssuedPersonalAccessToken($token, $secret);
    }
}
