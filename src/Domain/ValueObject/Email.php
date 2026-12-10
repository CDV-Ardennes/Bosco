<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

final readonly class Email
{
    /** @var non-empty-string */
    public private(set) string $value;

    public function __construct(string $value)
    {
        // Lowercase, so that the unique constraint on the email ignores the case.
        $normalized = strtolower(trim($value));

        if ('' === $normalized || !filter_var($normalized, \FILTER_VALIDATE_EMAIL)) {
            throw new ValueObjectException($value, 'Invalid email address');
        }

        $this->value = $normalized;
    }
}
