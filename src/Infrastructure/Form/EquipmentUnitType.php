<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentState;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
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
            ->add('statusComment', TextareaType::class, [
                'label' => 'equipment.field.status_comment',
                'help' => 'equipment.field.initial_status_comment_help',
                'required' => false,
            ])
            ->add('priceAtArrival', MoneyType::class, EquipmentUnitEditType::priceOptions())
            ->add('notes', TextareaType::class, EquipmentUnitEditType::notesOptions());
        EquipmentUnitEditType::addAttributeValues($builder, $options);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EquipmentUnitData::class]);
        EquipmentUnitEditType::configureAttributeOptions($resolver);
    }
}
