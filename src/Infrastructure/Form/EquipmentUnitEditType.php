<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form that changes the price at arrival and the notes of a unit.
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
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EquipmentUnitEditData::class]);
    }
}
