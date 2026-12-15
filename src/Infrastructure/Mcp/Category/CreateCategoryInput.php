<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use ApiPlatform\Metadata\ApiProperty;
use App\Domain\Model\ProcessingMode;

final class CreateCategoryInput
{
    #[ApiProperty(required: true)]
    public string $name;

    #[ApiProperty(required: true, schema: ['description' => 'how the equipment of the category is tracked', 'type' => 'string', 'enum' => [ProcessingMode::Quantity->value, ProcessingMode::Pooled->value, ProcessingMode::Individual->value]])]
    public string $processingMode;

    public ?string $description = null;

    /** @var list<AttributeDefinitionInput>|null the custom attributes of the equipment of the category, in order */
    public ?array $attributes = null;
}
