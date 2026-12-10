<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

final readonly class Slug
{
    public const int MAX_LENGTH = 100;

    public function __construct(public private(set) string $value)
    {
        if (\strlen($value) > self::MAX_LENGTH || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value)) {
            throw new ValueObjectException($value, 'Invalid slug');
        }
    }
}
