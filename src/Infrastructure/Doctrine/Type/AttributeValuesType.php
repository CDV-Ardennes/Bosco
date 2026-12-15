<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\AttributeValues;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\JsonType;

/**
 * The values of the custom attributes of an equipment or a unit, as a JSON object keyed by attribute id (ADR 0027).
 */
#[AsDbalType(self::NAME)]
final class AttributeValuesType extends JsonType
{
    public const string NAME = 'attribute_values';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!$value instanceof AttributeValues) {
            throw InvalidType::new($value, self::NAME, ['null', AttributeValues::class]);
        }

        // An empty PHP array would be a JSON list.
        return $value->isEmpty() ? '{}' : parent::convertToDatabaseValue($value->toArray(), $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): AttributeValues
    {
        if ($value instanceof AttributeValues) {
            return $value;
        }
        $data = parent::convertToPHPValue($value, $platform) ?? [];
        if (!\is_array($data)) {
            throw ValueNotConvertible::new($value, self::NAME, 'a JSON object is expected');
        }

        /** @var array<string, string|int|float|bool> $values */
        $values = $data;

        return new AttributeValues($values);
    }
}
