<?php
declare(strict_types=1);

namespace App\Domain\ValueObject\Id;

use App\Domain\Exception\ValueObjectException;
use Symfony\Component\Uid\Uuid;

final readonly class MaintenanceOperationId
{
    public private(set) Uuid $value;

    public function __construct(string $value)
    {
        try {
            $this->value = Uuid::fromString($value);
        } catch (\InvalidArgumentException) {
            throw new ValueObjectException($value, 'Invalid UUID format for MaintenanceOperationId');
        }
    }

    public function __toString(): string
    {
        return $this->value->toRfc4122();
    }

    public static function create(): self
    {
        return new self(Uuid::v7()->toRfc4122());
    }
}
