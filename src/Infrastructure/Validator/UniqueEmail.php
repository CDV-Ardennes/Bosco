<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Checks that no user of the platform has the email of a MemberData (ADR 0003). The message doesn't say which
 * association has the user.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueEmail extends Constraint
{
    public const string NOT_UNIQUE_ERROR = '4c1e9a57-2b8d-4f63-a0e5-7d3b6f9c2e18';

    protected const array ERROR_NAMES = [
        self::NOT_UNIQUE_ERROR => 'NOT_UNIQUE_ERROR',
    ];

    public string $message = 'This address is already used.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
