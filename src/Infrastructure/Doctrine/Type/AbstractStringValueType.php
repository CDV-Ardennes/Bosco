<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\StringType;

/**
 * Stores a value object that wraps a string, such as an Email, as a string column. The value object is built from the
 * string, and exposes it in its "value" property.
 *
 * @template-covariant T of object{value: string}
 */
abstract class AbstractStringValueType extends StringType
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
            return $value->value;
        }

        throw InvalidType::new($value, static::NAME, ['null', $class]);
    }

    /**
     * @return T|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?object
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
