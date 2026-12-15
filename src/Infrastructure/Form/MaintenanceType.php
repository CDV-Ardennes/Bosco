<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form that records a maintenance, or changes one. The operation rows are added and removed in the browser, from
 * the prototype of the collection (form_collection Stimulus controller).
 *
 * @extends AbstractType<MaintenanceData>
 */
final class MaintenanceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'label' => 'maintenance.field.date',
                'input' => 'datetime_immutable',
            ])
            ->add('performerMember', ChoiceType::class, [
                'label' => 'maintenance.field.performer_member',
                'help' => 'maintenance.field.performer_help',
                'required' => false,
                'choices' => $options['members'],
                'choice_value' => static fn (?User $user): ?string => null === $user ? null : (string) $user->id,
                'choice_label' => static fn (User $user): string => $user->firstName.' '.$user->lastName,
                'choice_translation_domain' => false,
                'placeholder' => 'maintenance.field.performer_member_placeholder',
            ])
            ->add('performerName', TextType::class, [
                'label' => 'maintenance.field.performer_name',
                'required' => false,
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'maintenance.field.comment',
                'required' => false,
            ]);

        if ($options['planned_operations']) {
            $builder->add('plannedOperations', CollectionType::class, [
                'label' => 'maintenance.field.planned_operations',
                'entry_type' => PlannedOperationRowType::class,
                'entry_options' => ['label' => false],
            ]);
        }

        $builder->add('operations', CollectionType::class, [
            'label' => $options['planned_operations'] ? 'maintenance.field.extra_operations' : 'maintenance.field.operations',
            // With planned operations to tick, the rows of the extra operations can stay empty.
            'required' => !$options['planned_operations'],
            'entry_type' => MaintenanceOperationType::class,
            'entry_options' => ['label' => false],
            'allow_add' => true,
            'allow_delete' => true,
            'prototype' => true,
            'delete_empty' => static fn (?MaintenanceOperationData $row): bool => null === $row || $row->isEmpty(),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MaintenanceData::class,
            'planned_operations' => false,
        ]);
        $resolver->setRequired('members');
        $resolver->setAllowedTypes('members', 'array');
        $resolver->setAllowedTypes('planned_operations', 'bool');
    }
}
