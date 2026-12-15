<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form that plans an operation, or changes a planned operation. The name field suggests the names of the
 * <datalist> that the template renders (MaintenanceOperationType::NAMES_LIST).
 *
 * @extends AbstractType<PlannedOperationData>
 */
final class PlannedOperationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'maintenance.field.operation_name',
                'help' => 'maintenance.field.operation_name_help',
                'attr' => ['list' => MaintenanceOperationType::NAMES_LIST, 'autocomplete' => 'off'],
            ])
            ->add('date', DateType::class, [
                'label' => 'maintenance.field.planned_date',
                'input' => 'datetime_immutable',
            ])
            ->add('note', TextareaType::class, [
                'label' => 'maintenance.field.note',
                'help' => 'maintenance.field.note_help',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PlannedOperationData::class]);
    }
}
