<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentState;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A state of the equipment, chosen among radio buttons that the form theme renders with the colour of each state
 * (equipment_state_widget).
 *
 * @extends AbstractType<EquipmentState>
 */
final class EquipmentStateType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => EquipmentState::class,
            'choice_label' => static fn (EquipmentState $state): string => 'equipment_state.'.$state->value,
            'expanded' => true,
        ]);
    }

    public function getParent(): string
    {
        return EnumType::class;
    }
}
