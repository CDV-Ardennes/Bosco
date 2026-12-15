<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\AttributeId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Validator\UniqueCategoryName;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The data of the category form. The association and the category are not form fields:
 * the controller sets them, and UniqueCategoryName uses them.
 */
#[UniqueCategoryName]
final class CategoryData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: Category::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    #[Assert\NotNull(message: 'Choose a processing mode.')]
    public ?ProcessingMode $processingMode = null;

    public ?string $description = null;

    /** @var list<AttributeDefinitionData> */
    #[Assert\Valid]
    public array $attributes = [];

    /**
     * The number of values that the member confirmed to drop, when a change of the attributes drops values of the
     * equipment (ADR 0027). The form sets it after it showed the number.
     */
    public int $confirmedDrops = 0;

    public function __construct(
        public readonly AssociationId $associationId,
        public readonly ?CategoryId $categoryId = null,
    ) {
    }

    public static function fromCategory(Category $category): self
    {
        $data = new self($category->association->id, $category->id);
        $data->name = $category->name;
        $data->processingMode = $category->processingMode;
        $data->description = $category->description;
        foreach ($category->attributes as $position => $attribute) {
            $data->attributes[] = AttributeDefinitionData::fromDefinition($attribute, $position);
        }

        return $data;
    }

    /**
     * Builds the attribute definitions from valid data, in the order of the positions. A row keeps the id of an
     * attribute of the category; any other row is a new attribute.
     *
     * @return list<AttributeDefinition>
     */
    public function attributeDefinitions(?Category $category = null): array
    {
        $rows = $this->attributes;
        usort($rows, static fn (AttributeDefinitionData $a, AttributeDefinitionData $b): int => (int) $a->position <=> (int) $b->position);

        return array_map(static function (AttributeDefinitionData $row) use ($category): AttributeDefinition {
            \assert(null !== $row->name && null !== $row->type);
            $existing = null === $row->id || '' === $row->id ? null : $category?->attribute($row->id);

            return new AttributeDefinition($existing->id ?? AttributeId::create(), $row->name, $row->type);
        }, $rows);
    }

    #[Assert\Callback]
    public function validateUniqueAttributeNames(ExecutionContextInterface $context): void
    {
        $names = [];
        foreach ($this->attributes as $index => $row) {
            $name = mb_strtolower(trim($row->name ?? ''));
            if ('' === $name) {
                continue;
            }
            if (isset($names[$name])) {
                $context->buildViolation('The category already has an attribute with this name.')
                    ->atPath(\sprintf('attributes[%s].name', $index))
                    ->addViolation();
            }
            $names[$name] = true;
        }
    }
}
