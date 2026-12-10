<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Checks that no other category of the association has the name of a CategoryData, without regard to case.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueCategoryName extends Constraint
{
    public const string NOT_UNIQUE_ERROR = 'b8a0f3c4-6d2e-4f1a-9c57-3e8d1b2a4f60';

    protected const array ERROR_NAMES = [
        self::NOT_UNIQUE_ERROR => 'NOT_UNIQUE_ERROR',
    ];

    public string $message = 'A category of the association already has this name.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
