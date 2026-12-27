<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Checks that no other storage location of the association has the name of a StorageLocationData, without regard to case.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueStorageLocationName extends Constraint
{
    public const string NOT_UNIQUE_ERROR = '55e86a42-91af-4e5b-8191-43284da9734f';

    protected const array ERROR_NAMES = [
        self::NOT_UNIQUE_ERROR => 'NOT_UNIQUE_ERROR',
    ];

    public string $message = 'A storage location of the association already has this name.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
