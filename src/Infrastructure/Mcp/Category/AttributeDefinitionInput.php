<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\ApiProperty;
use App\Domain\Model\AttributeType;
use App\Domain\ValueObject\AttributeDefinition;

/**
 * One new attribute of create_category or add_category_attributes.
 */
final class AttributeDefinitionInput
{
    /** unique in the category without regard to case, such as "Couleur" */
    #[ApiProperty(required: true)]
    public string $name;

    #[ApiProperty(required: true, schema: ['description' => 'the type of the values', 'type' => 'string', 'enum' => [AttributeType::Text->value, AttributeType::Number->value, AttributeType::Date->value, AttributeType::YesNo->value, AttributeType::Url->value]])]
    public string $type;

    /**
     * The tool provider maps the top level only, so the attributes arrive as arrays, already checked against the
     * schema.
     *
     * @param list<array{name: string, type: string}> $attributes
     *
     * @return list<AttributeDefinition>
     */
    public static function definitions(array $attributes): array
    {
        return array_map(static fn (array $attribute): AttributeDefinition => AttributeDefinition::create($attribute['name'], AttributeType::from($attribute['type'])), $attributes);
    }
}
