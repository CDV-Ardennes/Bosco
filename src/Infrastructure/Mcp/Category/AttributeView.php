<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Category;

use App\Domain\ValueObject\AttributeDefinition;

final readonly class AttributeView
{
    public function __construct(
        /** unique in the category, such as "Filtre à huile" */
        public string $name,
        /** text, number, date, yes_no or url */
        public string $type,
    ) {
    }

    public static function fromDefinition(AttributeDefinition $definition): self
    {
        return new self($definition->name, $definition->type->value);
    }
}
