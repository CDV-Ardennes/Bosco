<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\AttributeDefinition;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\JsonType;

/**
 * The attribute definitions of a category, as a JSON list of {id, name, type} (ADR 0027).
 */
#[AsDbalType(self::NAME)]
final class AttributeDefinitionsType extends JsonType
{
    public const string NAME = 'attribute_definitions';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!\is_array($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'array']);
        }

        return parent::convertToDatabaseValue(
            array_map(static fn (mixed $definition): array => $definition instanceof AttributeDefinition ? $definition->toArray() : throw InvalidType::new($definition, self::NAME, [AttributeDefinition::class]), array_values($value)),
            $platform,
        );
    }

    /**
     * @return list<AttributeDefinition>
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): array
    {
        $data = parent::convertToPHPValue($value, $platform) ?? [];
        if (!\is_array($data)) {
            throw ValueNotConvertible::new($value, self::NAME, 'a JSON list is expected');
        }

        /** @var list<array{id: string, name: string, type: string}> $rows */
        $rows = $data;
        try {
            return array_map(AttributeDefinition::fromArray(...), $rows);
        } catch (\Throwable $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
