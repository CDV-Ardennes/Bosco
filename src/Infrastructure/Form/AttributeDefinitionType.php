<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\AttributeType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One attribute row of the category form. The template of the form renders it with the buttons of the form_collection
 * Stimulus controller.
 *
 * @extends AbstractType<AttributeDefinitionData>
 */
final class AttributeDefinitionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('id', HiddenType::class)
            ->add('name', TextType::class, ['label' => 'category.field.attribute_name'])
            ->add('type', EnumType::class, [
                'class' => AttributeType::class,
                'label' => 'category.field.attribute_type',
                'choice_label' => static fn (AttributeType $type): string => 'attribute_type.'.$type->value,
            ])
            ->add('position', HiddenType::class, [
                'attr' => ['data-form-collection-target' => 'position'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AttributeDefinitionData::class,
            'block_prefix' => 'attribute_definition',
        ]);
    }
}
