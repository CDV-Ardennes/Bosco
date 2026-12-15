<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\AttributeType;
use App\Domain\ValueObject\Id\AttributeId;

/**
 * A custom attribute of a category, such as « Filtre à huile » (text) (ADR 0027). The values are keyed by the id, so a
 * rename keeps them.
 */
final readonly class AttributeDefinition
{
    public const int NAME_MAX_LENGTH = 100;

    public private(set) string $name;

    public function __construct(
        public private(set) AttributeId $id,
        string $name,
        public private(set) AttributeType $type,
    ) {
        $name = trim($name);
        if ('' === $name) {
            throw CategoryException::emptyAttributeName();
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw CategoryException::attributeNameTooLong(self::NAME_MAX_LENGTH);
        }

        $this->name = $name;
    }

    public static function create(string $name, AttributeType $type): self
    {
        return new self(AttributeId::create(), $name, $type);
    }

    /**
     * @return array{id: string, name: string, type: string}
     */
    public function toArray(): array
    {
        return ['id' => (string) $this->id, 'name' => $this->name, 'type' => $this->type->value];
    }

    /**
     * @param array{id: string, name: string, type: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(new AttributeId($data['id']), $data['name'], AttributeType::from($data['type']));
    }
}
