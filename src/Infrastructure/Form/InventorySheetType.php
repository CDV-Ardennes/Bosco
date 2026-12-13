<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The fields depend on the processing mode of the equipment (ADR 0014):
 *
 * - Quantity: the counted quantity and notes, no photo;
 * - Pooled: the unit (a new sheet only), present or out of service, a comment and a photo;
 * - Individual: the state found, a comment and a photo.
 *
 * The "draft" button saves the sheet as a draft, the "validate" button saves and validates it.
 *
 * @extends AbstractType<InventorySheetData>
 */
final class InventorySheetType extends AbstractType
{
    public const string GROUP_QUANTITY = 'quantity';
    public const string GROUP_POOLED = 'pooled';
    public const string GROUP_INDIVIDUAL = 'individual';
    public const string GROUP_UNIT = 'unit';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $processingMode = $options['processing_mode'];
        \assert($processingMode instanceof ProcessingMode);

        if (ProcessingMode::Quantity === $processingMode) {
            $builder->add('quantity', IntegerType::class, [
                'label' => 'inventory.sheet.field.quantity',
                'help' => 'inventory.sheet.field.quantity_help',
                'help_translation_parameters' => ['%quantity%' => $options['current_quantity']],
                'attr' => ['min' => 1, 'inputmode' => 'numeric'],
            ]);
        }
        if (null !== $options['units']) {
            $builder->add('unit', ChoiceType::class, [
                'label' => 'inventory.sheet.field.unit',
                'help' => 'inventory.sheet.field.unit_help',
                'choices' => $options['units'],
                'choice_value' => static fn (?EquipmentUnit $unit): string => (string) $unit?->id,
                'choice_label' => static fn (EquipmentUnit $unit): string => $unit->label,
                'choice_translation_domain' => false,
            ]);
        }
        if (ProcessingMode::Pooled === $processingMode) {
            $builder->add('unitResult', ChoiceType::class, [
                'label' => 'inventory.sheet.field.unit_result',
                'choices' => [
                    'inventory.sheet.unit_result.present' => InventorySheetData::PRESENT,
                    'inventory.sheet.unit_result.out_of_service' => InventorySheetData::OUT_OF_SERVICE,
                ],
                'expanded' => true,
                'block_prefix' => 'equipment_state',
            ]);
        }
        if (ProcessingMode::Individual === $processingMode) {
            $builder->add('state', EnumType::class, [
                'class' => EquipmentState::class,
                'choices' => $options['states'],
                'label' => 'inventory.sheet.field.state',
                'choice_label' => static fn (EquipmentState $state): string => 'equipment_state.'.$state->value,
                'expanded' => true,
                'block_prefix' => 'equipment_state',
            ]);
        }

        $builder->add('comment', TextareaType::class, [
            'label' => ProcessingMode::Quantity === $processingMode ? 'inventory.sheet.field.notes' : 'inventory.sheet.field.comment',
            'required' => false,
        ]);
        if (ProcessingMode::Quantity !== $processingMode) {
            $builder->add('photo', FileType::class, [
                'label' => 'inventory.sheet.field.photo',
                'help' => 'inventory.sheet.field.photo_help',
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp,image/heic', 'capture' => 'environment'],
            ]);
        }

        $builder
            ->add('draft', SubmitType::class, [
                'label' => 'inventory.sheet.action.draft',
                'attr' => ['class' => 'button button--secondary'],
            ])
            ->add('validate', SubmitType::class, [
                'label' => 'inventory.sheet.action.validate',
                'attr' => ['class' => 'button'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => InventorySheetData::class,
            'units' => null,
            'states' => [],
            'current_quantity' => null,
            'validation_groups' => static function (FormInterface $form): array {
                $config = $form->getConfig();
                $processingMode = $config->getOption('processing_mode');
                \assert($processingMode instanceof ProcessingMode);

                $groups = ['Default', $processingMode->value];
                if (null !== $config->getOption('units')) {
                    $groups[] = self::GROUP_UNIT;
                }

                return $groups;
            },
        ]);
        $resolver->setRequired('processing_mode');
        $resolver->setAllowedTypes('processing_mode', ProcessingMode::class);
        $resolver->setAllowedTypes('units', ['null', 'array']);
        $resolver->setAllowedTypes('states', 'array');
        $resolver->setAllowedTypes('current_quantity', ['null', 'int']);
    }
}
