<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\ProcessingMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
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
            ])
            ->add('description', TextareaType::class, [
                'label' => 'category.field.description',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CategoryData::class]);
    }
}
