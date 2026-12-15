<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Model\AttributeType;

/**
 * What a new list of attribute definitions changes for the values: the removed attributes, and the attributes whose
 * type changes. A rename or a new order changes no value (ADR 0027).
 */
final readonly class AttributeChange
{
    /**
     * @param list<string>                                       $removed the ids of the removed attributes
     * @param array<string, array{AttributeType, AttributeType}> $retyped the old and the new type, by attribute id
     */
    private function __construct(
        public array $removed,
        public array $retyped,
    ) {
    }

    /**
     * @param list<AttributeDefinition> $old
     * @param list<AttributeDefinition> $new
     */
    public static function between(array $old, array $new): self
    {
        $newById = [];
        foreach ($new as $definition) {
            $newById[(string) $definition->id] = $definition;
        }

        $removed = [];
        $retyped = [];
        foreach ($old as $definition) {
            $id = (string) $definition->id;
            if (!isset($newById[$id])) {
                $removed[] = $id;
            } elseif ($newById[$id]->type !== $definition->type) {
                $retyped[$id] = [$definition->type, $newById[$id]->type];
            }
        }

        return new self($removed, $retyped);
    }

    public function isEmpty(): bool
    {
        return [] === $this->removed && [] === $this->retyped;
    }
}
