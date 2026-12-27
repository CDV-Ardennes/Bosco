<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\AttributeValues;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Adds a unit to a pooled equipment (EquipmentUnitData), or edits it (is_new: false, EquipmentUnitEditData). The label
 * and the state of a unit don't change in this form.
 *
 * @extends AbstractType<EquipmentUnitData|EquipmentUnitEditData>
 */
final class EquipmentUnitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['is_new']) {
            $builder
                ->add('label', TextType::class, [
                    'label' => 'equipment.unit.field.label',
                    'help' => 'equipment.unit.field.label_help',
                ])
                ->add('state', EquipmentStateType::class, [
                    'choices' => EquipmentState::initialStates(),
                    'label' => 'equipment.field.initial_state',
                ])
                ->add('statusComment', TextareaType::class, [
                    'label' => 'equipment.field.status_comment',
                    'help' => 'equipment.field.initial_status_comment_help',
                    'required' => false,
                ]);
        }
        $builder
            ->add('priceAtArrival', CentsType::class, [
                'label' => 'equipment.unit.field.price_at_arrival',
                'help' => 'equipment.unit.field.price_at_arrival_help',
                'required' => false,
            ])
            ->add('storageLocation', ChoiceType::class, [
                'label' => 'equipment.field.location',
                'required' => false,
                'choices' => $options['storage_locations'],
                'choice_value' => static fn (?StorageLocation $location): ?string => null === $location ? null : (string) $location->id,
                'choice_label' => static fn (StorageLocation $location): string => $location->name,
                'choice_translation_domain' => false,
                'placeholder' => 'equipment.unit.field.location_inherited',
            ])
            ->add('locationDetail', TextType::class, [
                'label' => 'equipment.field.location_detail',
                'help' => 'equipment.unit.field.location_detail_help',
                'required' => false,
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'equipment.unit.field.notes',
                'help' => 'equipment.unit.field.notes_help',
                'required' => false,
            ]);
        if ([] !== $options['attributes']) {
            $builder->add('attributeValues', AttributeValuesType::class, [
                'definitions' => $options['attributes'],
                'inherited' => $options['inherited_attribute_values'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => static fn (Options $options): string => $options['is_new'] ? EquipmentUnitData::class : EquipmentUnitEditData::class,
            'is_new' => true,
            // The custom attributes of the category, and the values of the equipment that the unit takes by default.
            'attributes' => [],
            'inherited_attribute_values' => null,
            // The locations of the association.
            'storage_locations' => [],
        ]);
        $resolver->setAllowedTypes('is_new', 'bool');
        $resolver->setAllowedTypes('attributes', AttributeDefinition::class.'[]');
        $resolver->setAllowedTypes('storage_locations', StorageLocation::class.'[]');
        $resolver->setAllowedTypes('inherited_attribute_values', ['null', AttributeValues::class]);
    }
}
