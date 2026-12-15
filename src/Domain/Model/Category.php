<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\CategoryException;
use App\Domain\ValueObject\AttributeChange;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\Id\AttributeId;
use App\Domain\ValueObject\Id\CategoryId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * A category of equipment of an association. Its processing mode says how the equipment is tracked.
 *
 * The name is unique in the association, without regard to case. The form validation checks this rule,
 * the domain and the database don't (ADR 0009).
 *
 * The custom attributes are an ordered list, and their names are unique in the category (ADR 0027). The equipment of
 * the category holds their values.
 */
#[Entity]
#[Table(name: 'category')]
class Category
{
    public const int NAME_MAX_LENGTH = 100;

    #[Id]
    #[Column(type: 'category_id')]
    public private(set) CategoryId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[Column(length: self::NAME_MAX_LENGTH)]
    public private(set) string $name;

    #[Column(length: 16, enumType: ProcessingMode::class)]
    public private(set) ProcessingMode $processingMode;

    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $description;

    /** @var list<AttributeDefinition> in the order of the forms and the equipment page */
    #[Column(type: 'attribute_definitions', options: ['jsonb' => true])]
    public private(set) array $attributes = [];

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    public function __construct(
        Association $association,
        string $name,
        ProcessingMode $processingMode,
        ?string $description = null,
    ) {
        $this->id = CategoryId::create();
        $this->association = $association;
        $this->name = self::validName($name);
        $this->processingMode = $processingMode;
        $this->description = self::normalizedDescription($description);
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public function rename(string $name): void
    {
        $this->name = self::validName($name);
        $this->touch();
    }

    public function changeProcessingMode(ProcessingMode $processingMode): void
    {
        $this->processingMode = $processingMode;
        $this->touch();
    }

    /**
     * @param string|null $description null or an empty string removes the description
     */
    public function describe(?string $description): void
    {
        $this->description = self::normalizedDescription($description);
        $this->touch();
    }

    /**
     * Replaces the list of attributes. A definition keeps its values when its id stays in the list, even when it is
     * renamed or moved. The caller applies the returned change to the equipment of the category.
     *
     * @param list<AttributeDefinition> $attributes
     *
     * @throws CategoryException when two attributes have the same name, without regard to case
     */
    public function defineAttributes(array $attributes): AttributeChange
    {
        $names = [];
        foreach ($attributes as $attribute) {
            $name = mb_strtolower($attribute->name);
            if (isset($names[$name])) {
                throw CategoryException::duplicateAttributeName($attribute->name);
            }
            $names[$name] = true;
        }

        $change = AttributeChange::between($this->attributes, $attributes);
        $toArray = static fn (AttributeDefinition $attribute): array => $attribute->toArray();
        // Doctrine compares the list by identity: a new list with the same definitions would write an empty change.
        if (array_map($toArray, $this->attributes) !== array_map($toArray, $attributes)) {
            $this->attributes = $attributes;
            $this->touch();
        }

        return $change;
    }

    public function attribute(AttributeId|string $id): ?AttributeDefinition
    {
        $id = (string) $id;
        foreach ($this->attributes as $attribute) {
            if ((string) $attribute->id === $id) {
                return $attribute;
            }
        }

        return null;
    }

    /**
     * Finds an attribute by its name, trimmed and without regard to case.
     *
     * @throws CategoryException when no attribute has this name
     */
    public function attributeByName(string $name): AttributeDefinition
    {
        $normalized = mb_strtolower(trim($name));
        foreach ($this->attributes as $attribute) {
            if (mb_strtolower($attribute->name) === $normalized) {
                return $attribute;
            }
        }

        throw CategoryException::attributeNotFound(trim($name), array_map(static fn (AttributeDefinition $attribute): string => $attribute->name, $this->attributes));
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }

    private static function validName(string $name): string
    {
        $name = trim($name);
        if ('' === $name) {
            throw CategoryException::emptyName();
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw CategoryException::nameTooLong(self::NAME_MAX_LENGTH);
        }

        return $name;
    }

    private static function normalizedDescription(?string $description): ?string
    {
        $description = trim($description ?? '');

        return '' === $description ? null : $description;
    }
}
