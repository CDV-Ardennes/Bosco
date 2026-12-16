<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\Id;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

/**
 * Stores a typed identifier as a UUID column. Each subclass is the DBAL type of one Id class (ADR 0001).
 *
 * @template-covariant T of Id
 */
abstract class AbstractIdType extends GuidType
{
    public const string NAME = '';

    /**
     * @return class-string<T>
     */
    abstract protected function valueClass(): string;

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        $class = $this->valueClass();
        if (null === $value) {
            return null;
        }

        if ($value instanceof $class) {
            return (string) $value;
        }

        throw InvalidType::new($value, static::NAME, ['null', $class]);
    }

    /**
     * @return T|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Id
    {
        $class = $this->valueClass();
        if (null === $value || $value instanceof $class) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, static::NAME, ['null', 'string', $class]);
        }

        try {
            return new $class($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, static::NAME, $e->getMessage(), $e);
        }
    }
}
