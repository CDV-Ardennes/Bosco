<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One planned operation in the form that records a maintenance. The template labels the checkbox with the name and the
 * date of the operation.
 *
 * @extends AbstractType<PlannedOperationRowData>
 */
final class PlannedOperationRowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('done', CheckboxType::class, ['required' => false])
            ->add('remark', TextType::class, [
                'label' => 'maintenance.field.remark',
                'required' => false,
            ])
            ->add('cost', MoneyType::class, MaintenanceOperationType::costOptions());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PlannedOperationRowData::class,
            'empty_data' => null,
            'block_prefix' => 'planned_operation_row',
        ]);
    }
}
