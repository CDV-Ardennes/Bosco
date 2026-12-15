<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One operation row of the maintenance form.
 *
 * @extends AbstractType<MaintenanceOperationData>
 */
final class MaintenanceOperationType extends AbstractType
{
    /** The id of the <datalist> of the operation names, rendered by the template of the form. */
    public const string NAMES_LIST = 'maintenance-operation-names';

    /**
     * The options of the cost field, shared with the rows of the planned operations.
     *
     * @return array<string, mixed>
     */
    public static function costOptions(): array
    {
        return [
            'label' => 'maintenance.field.cost',
            'required' => false,
            'divisor' => 100,
            'input' => 'integer',
            // The label says the currency, as in the equipment forms.
            'currency' => false,
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('id', HiddenType::class)
            ->add('name', TextType::class, [
                'label' => 'maintenance.field.operation_name',
                'attr' => ['list' => self::NAMES_LIST, 'autocomplete' => 'off'],
            ])
            ->add('remark', TextType::class, [
                'label' => 'maintenance.field.remark',
                'required' => false,
            ])
            ->add('cost', MoneyType::class, self::costOptions());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MaintenanceOperationData::class,
            'block_prefix' => 'maintenance_operation',
        ]);
    }
}
