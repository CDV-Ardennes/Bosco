<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Infrastructure\Validator\UsageGuide;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The upload form of the usage guide of an equipment (ADR 0037).
 *
 * @extends AbstractType<UsageGuideData>
 */
final class UsageGuideType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'usage_guide.field.file',
            'help' => 'usage_guide.field.file_help',
            'attr' => ['accept' => UsageGuide::MIME_TYPE],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => UsageGuideData::class]);
    }
}
