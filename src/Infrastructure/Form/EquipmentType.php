<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\AttributeDefinition;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The fields depend on the processing mode of the category. The initial state is chosen at the creation only,
 * and a pooled equipment has no state: its units have one.
 *
 * @extends AbstractType<EquipmentData>
 */
final class EquipmentType extends AbstractType
{
    public const string GROUP_QUANTITY = 'quantity';
    public const string GROUP_INDIVIDUAL = 'individual';
    public const string GROUP_INITIAL_STATE = 'initial_state';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $processingMode = $options['processing_mode'];
        \assert($processingMode instanceof ProcessingMode);

        $builder
            ->add('name', TextType::class, ['label' => 'equipment.field.name'])
            ->add('inventoryEntryDate', DateType::class, [
                'label' => 'equipment.field.inventory_entry_date',
                'input' => 'datetime_immutable',
            ]);

        if (ProcessingMode::Quantity === $processingMode) {
            $builder->add('quantity', IntegerType::class, [
                'label' => 'equipment.field.quantity',
                'attr' => ['min' => 1],
            ]);
        }
        if (ProcessingMode::Individual === $processingMode) {
            $builder->add('serialNumber', TextType::class, [
                'label' => 'equipment.field.serial_number',
                'required' => false,
            ]);
        }
        if ($options['is_new'] && ProcessingMode::Pooled !== $processingMode) {
            $builder->add('state', EquipmentStateType::class, [
                'choices' => EquipmentState::initialStates(),
                'label' => 'equipment.field.initial_state',
            ]);
            $builder->add('statusComment', TextareaType::class, [
                'label' => 'equipment.field.status_comment',
                'help' => 'equipment.field.initial_status_comment_help',
                'required' => false,
            ]);
        }

        $builder
            ->add('manufacturingYear', TextType::class, [
                'label' => 'equipment.field.manufacturing_year',
                'required' => false,
                'attr' => ['inputmode' => 'numeric', 'maxlength' => 4],
            ])
            ->add('priceAtArrival', CentsType::class, [
                'label' => 'equipment.field.price_at_arrival',
                'help' => 'equipment.field.price_help',
                'required' => false,
            ])
            // A text field: NumberType would round a third decimal instead of refusing it.
            ->add('yearlyDecrease', TextType::class, [
                'label' => 'equipment.field.yearly_decrease',
                'help' => 'equipment.field.yearly_decrease_help',
                'required' => false,
                'attr' => ['inputmode' => 'decimal', 'maxlength' => 6],
            ])
            ->add('estimatedReplacementPrice', CentsType::class, [
                'label' => 'equipment.field.estimated_replacement_price',
                'help' => 'equipment.field.price_help',
                'required' => false,
            ])
            ->add('storageLocation', ChoiceType::class, [
                'label' => 'equipment.field.location',
                'required' => false,
                'choices' => $options['storage_locations'],
                'choice_value' => static fn (?StorageLocation $location): ?string => null === $location ? null : (string) $location->id,
                'choice_label' => static fn (StorageLocation $location): string => $location->name,
                'choice_translation_domain' => false,
                'placeholder' => 'equipment.field.location_none',
            ])
            ->add('locationDetail', TextType::class, [
                'label' => 'equipment.field.location_detail',
                'help' => 'equipment.field.location_detail_help',
                'required' => false,
            ])
            ->add('internalReference', TextType::class, [
                'label' => 'equipment.field.internal_reference',
                'required' => false,
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'equipment.field.notes',
                'required' => false,
            ]);

        if ([] !== $options['attributes']) {
            $builder->add('attributeValues', AttributeValuesType::class, ['definitions' => $options['attributes']]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EquipmentData::class,
            'is_new' => false,
            // The custom attributes of the category (ADR 0027).
            'attributes' => [],
            // The locations of the association.
            'storage_locations' => [],
            'validation_groups' => static function (FormInterface $form): array {
                $config = $form->getConfig();
                $processingMode = $config->getOption('processing_mode');
                \assert($processingMode instanceof ProcessingMode);

                $groups = ['Default', $processingMode->value];
                if ($config->getOption('is_new') && ProcessingMode::Pooled !== $processingMode) {
                    $groups[] = self::GROUP_INITIAL_STATE;
                }

                return $groups;
            },
        ]);
        $resolver->setRequired('processing_mode');
        $resolver->setAllowedTypes('processing_mode', ProcessingMode::class);
        $resolver->setAllowedTypes('is_new', 'bool');
        $resolver->setAllowedTypes('attributes', AttributeDefinition::class.'[]');
        $resolver->setAllowedTypes('storage_locations', StorageLocation::class.'[]');
    }
}
