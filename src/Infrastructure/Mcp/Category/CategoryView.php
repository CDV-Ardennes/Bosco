<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use App\Domain\Model\Category;

final readonly class CategoryView
{
    public function __construct(
        public string $id,
        public string $name,
        /** quantity, pooled or individual: how the equipment of the category is tracked */
        public string $processingMode,
        public ?string $description,
        /** @var list<AttributeView> the custom attributes of the equipment of the category, in order */
        public array $attributes,
    ) {
    }

    public static function fromCategory(Category $category): self
    {
        return new self(
            (string) $category->id,
            $category->name,
            $category->processingMode->value,
            $category->description,
            array_map(AttributeView::fromDefinition(...), $category->attributes),
        );
    }
}
