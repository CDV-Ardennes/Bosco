<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\AttributeValues;

final readonly class AttributeValueView
{
    public function __construct(
        /** the name of the attribute of the category */
        public string $name,
        /** a text, a number, a date in Y-m-d, a boolean for yes/no, or a URL */
        public string|int|float|bool $value,
    ) {
    }

    /**
     * The values that are set, in the order of the attributes of the category.
     *
     * @param list<AttributeDefinition> $definitions
     *
     * @return list<self>
     */
    public static function list(array $definitions, AttributeValues $values): array
    {
        $views = [];
        foreach ($definitions as $definition) {
            $value = $values->get((string) $definition->id);
            if (null !== $value) {
                $views[] = new self($definition->name, $value);
            }
        }

        return $views;
    }
}
