<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Checks that a slug is not reserved for the platform, and that no association has it (ADR 0035).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class AvailableSlug extends Constraint
{
    public const string RESERVED_ERROR = '0d5f7b1e-93a4-4c28-8e6b-2f1c7a9d4b30';
    public const string NOT_UNIQUE_ERROR = 'e27c4a86-5b1d-4f97-b3c0-6a8d9e2f7c15';

    protected const array ERROR_NAMES = [
        self::RESERVED_ERROR => 'RESERVED_ERROR',
        self::NOT_UNIQUE_ERROR => 'NOT_UNIQUE_ERROR',
    ];

    public string $reservedMessage = 'Bosco already uses this URL. Choose another one.';
    public string $notUniqueMessage = 'Another association already has this URL.';
}
