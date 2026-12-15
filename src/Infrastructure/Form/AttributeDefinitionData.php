<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\AttributeType;
use App\Domain\ValueObject\AttributeDefinition;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One attribute row of the category form.
 */
final class AttributeDefinitionData
{
    /** The id of an attribute of the category. Null for a new attribute. */
    public ?string $id = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: AttributeDefinition::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    #[Assert\NotNull(message: 'Choose a type.')]
    public ?AttributeType $type = AttributeType::Text;

    /** The rank of the row in the list, a hidden field that the buttons of the form_collection Stimulus controller change. */
    public ?string $position = null;

    public static function fromDefinition(AttributeDefinition $definition, int $position): self
    {
        $data = new self();
        $data->id = (string) $definition->id;
        $data->name = $definition->name;
        $data->type = $definition->type;
        $data->position = (string) $position;

        return $data;
    }
}
