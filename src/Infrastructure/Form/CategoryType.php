<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\ProcessingMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CategoryData>
 */
final class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'category.field.name',
            ])
            ->add('processingMode', EnumType::class, [
                'class' => ProcessingMode::class,
                'label' => 'category.field.processing_mode',
                'choice_label' => static fn (ProcessingMode $mode): string => 'processing_mode.'.$mode->value,
                'expanded' => true,
                'block_prefix' => 'processing_mode',
                // A disabled field keeps the current value when the form is submitted.
                'disabled' => $options['processing_mode_locked'],
                'help' => $options['processing_mode_locked'] ? 'category.field.processing_mode_locked' : null,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'category.field.description',
                'required' => false,
            ])
            ->add('attributes', CollectionType::class, [
                'label' => 'category.field.attributes',
                'help' => 'category.field.attributes_help',
                // The rows have required fields. The list itself can be empty: its legend says it is optional.
                'entry_type' => AttributeDefinitionType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'prototype' => true,
            ])
            // Set by the controller after it showed how many values the change drops (ADR 0027).
            ->add('confirmedDrops', HiddenType::class, ['empty_data' => '0']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CategoryData::class,
            // True when the category has equipment: its processing mode cannot change (ADR 0012).
            'processing_mode_locked' => false,
        ]);
        $resolver->setAllowedTypes('processing_mode_locked', 'bool');
    }
}
