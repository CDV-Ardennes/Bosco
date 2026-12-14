<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentState;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<EquipmentUnitData>
 */
final class EquipmentUnitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, [
                'label' => 'equipment.unit.field.label',
                'help' => 'equipment.unit.field.label_help',
            ])
            ->add('state', EnumType::class, [
                'class' => EquipmentState::class,
                'choices' => EquipmentState::initialStates(),
                'label' => 'equipment.field.initial_state',
                'choice_label' => static fn (EquipmentState $state): string => 'equipment_state.'.$state->value,
                'expanded' => true,
                'block_prefix' => 'equipment_state',
            ])
            ->add('priceAtArrival', MoneyType::class, EquipmentUnitPriceType::priceOptions());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EquipmentUnitData::class]);
    }
}
