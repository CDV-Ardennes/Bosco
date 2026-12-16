<?php
declare(strict_types=1);

namespace App\Domain\ValueObject\Id;

use App\Domain\Exception\ValueObjectException;
use Symfony\Component\Uid\Uuid;

/**
 * A UUID that identifies one kind of aggregate. Each kind has its own final subclass, so that an EquipmentId can't be
 * passed where a CategoryId is expected.
 */
abstract readonly class Id
{
    public private(set) Uuid $value;

    final public function __construct(string $value)
    {
        try {
            $this->value = Uuid::fromString($value);
        } catch (\InvalidArgumentException) {
            throw new ValueObjectException($value, \sprintf('Invalid UUID format for %s', new \ReflectionClass(static::class)->getShortName()));
        }
    }

    public function __toString(): string
    {
        return $this->value->toRfc4122();
    }

    public static function create(): static
    {
        return new static(Uuid::v7()->toRfc4122());
    }

    public function equals(self $other): bool
    {
        return $other instanceof static && $this->value->equals($other->value);
    }
}
