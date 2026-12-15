<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

/**
 * The values of the custom attributes of an equipment or a unit, by attribute id (ADR 0027). An attribute with no value
 * has no key. The values are valid for the type of their attribute: AttributeType::validValue() checks them first.
 */
final readonly class AttributeValues
{
    /** @var array<string, string|int|float|bool> */
    private array $values;

    /**
     * @param array<string, string|int|float|bool> $values
     */
    public function __construct(array $values = [])
    {
        // PostgreSQL sorts the keys of a jsonb object: sorted keys let two equal sets of values compare equal.
        ksort($values, \SORT_STRING);
        $this->values = $values;
    }

    public function equals(self $other): bool
    {
        return $this->values === $other->values;
    }

    public function get(string $attributeId): string|int|float|bool|null
    {
        return $this->values[$attributeId] ?? null;
    }

    /**
     * A null value removes the attribute.
     */
    public function with(string $attributeId, string|int|float|bool|null $value): self
    {
        $values = $this->values;
        if (null === $value) {
            unset($values[$attributeId]);
        } else {
            $values[$attributeId] = $value;
        }

        return new self($values);
    }

    /**
     * Removes the values of the removed attributes, and converts the values of the retyped attributes. A value that
     * can't be converted is dropped.
     *
     * @return array{self, int} the new values, and the number of values dropped
     */
    public function applying(AttributeChange $change): array
    {
        $values = $this->values;
        $dropped = 0;
        foreach ($change->removed as $id) {
            if (isset($values[$id])) {
                unset($values[$id]);
                ++$dropped;
            }
        }
        foreach ($change->retyped as $id => [$from, $to]) {
            if (!isset($values[$id])) {
                continue;
            }
            $converted = $to->convert($values[$id], $from);
            if (null === $converted) {
                unset($values[$id]);
                ++$dropped;
            } else {
                $values[$id] = $converted;
            }
        }

        return [new self($values), $dropped];
    }

    public function isEmpty(): bool
    {
        return [] === $this->values;
    }

    /**
     * @return array<string, string|int|float|bool>
     */
    public function toArray(): array
    {
        return $this->values;
    }
}
