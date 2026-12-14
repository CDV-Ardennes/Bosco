<?php
declare(strict_types=1);

namespace App\Application\AccessToken;

use App\Domain\Model\PersonalAccessToken;

/**
 * A new token, with its secret. The secret exists only in this object: it is shown once, then lost.
 */
final readonly class IssuedPersonalAccessToken
{
    public function __construct(
        public PersonalAccessToken $token,
        #[\SensitiveParameter]
        public string $secret,
    ) {
    }
}
