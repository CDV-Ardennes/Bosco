<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\ApiProperty;

final class AddCategoryAttributesInput
{
    /** the id of the category, see list_categories */
    #[ApiProperty(required: true)]
    public string $categoryId;

    /** @var list<AttributeDefinitionInput> the new attributes, in order */
    #[ApiProperty(required: true)]
    public array $attributes;
}
