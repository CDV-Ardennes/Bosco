<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\AttributeValues;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form that changes the price at arrival, the notes and the attribute values of a unit.
 *
 * @extends AbstractType<EquipmentUnitEditData>
 */
final class EquipmentUnitEditType extends AbstractType
{
    /**
     * The options of the price field, shared with the form that adds a unit.
     *
     * @return array<string, mixed>
     */
    public static function priceOptions(): array
    {
        return [
            'label' => 'equipment.unit.field.price_at_arrival',
            'help' => 'equipment.unit.field.price_at_arrival_help',
            'required' => false,
            'divisor' => 100,
            'input' => 'integer',
            // The label says the currency: the symbol of the widget would sit under the input.
            'currency' => false,
        ];
    }

    /**
     * The options of the notes field, shared with the form that adds a unit.
     *
     * @return array<string, mixed>
     */
    public static function notesOptions(): array
    {
        return [
            'label' => 'equipment.unit.field.notes',
            'help' => 'equipment.unit.field.notes_help',
            'required' => false,
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('priceAtArrival', MoneyType::class, self::priceOptions())
            ->add('notes', TextareaType::class, self::notesOptions());
        self::addAttributeValues($builder, $options);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EquipmentUnitEditData::class]);
        self::configureAttributeOptions($resolver);
    }

    /**
     * Adds the attribute fields of the category, shared with the form that adds a unit (ADR 0027).
     *
     * @template T
     *
     * @param FormBuilderInterface<T> $builder
     * @param array<string, mixed>    $options
     */
    public static function addAttributeValues(FormBuilderInterface $builder, array $options): void
    {
        if ([] !== $options['attributes']) {
            $builder->add('attributeValues', AttributeValuesType::class, [
                'definitions' => $options['attributes'],
                'inherited' => $options['inherited_attribute_values'],
            ]);
        }
    }

    public static function configureAttributeOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // The custom attributes of the category, and the values of the equipment that the unit takes by default.
            'attributes' => [],
            'inherited_attribute_values' => null,
        ]);
        $resolver->setAllowedTypes('attributes', AttributeDefinition::class.'[]');
        $resolver->setAllowedTypes('inherited_attribute_values', ['null', AttributeValues::class]);
    }
}
