<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentUnit;
use App\Infrastructure\Validator\Photo;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The public defect report form (ADR 0017). The "units" option lists the units that the reporter can choose, for a
 * pooled equipment when the URL doesn't name a unit. The choice is optional.
 *
 * @extends AbstractType<DefectReportData>
 */
final class DefectReportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (null !== $options['units']) {
            $builder->add('unit', ChoiceType::class, [
                'label' => 'defect_report.field.unit',
                'help' => 'defect_report.field.unit_help',
                'choices' => $options['units'],
                'choice_value' => static fn (?EquipmentUnit $unit): string => (string) $unit?->id,
                'choice_label' => static fn (EquipmentUnit $unit): string => $unit->label,
                'choice_translation_domain' => false,
                'placeholder' => 'defect_report.field.unit_placeholder',
                'required' => false,
            ]);
        }

        $builder
            ->add('title', TextType::class, [
                'label' => 'defect_report.field.title',
                'help' => 'defect_report.field.title_help',
            ])
            ->add('description', TextareaType::class, ['label' => 'defect_report.field.description'])
            ->add('photo', FileType::class, [
                'label' => 'defect_report.field.photo',
                'help' => 'defect_report.field.photo_help',
                'required' => false,
                'attr' => ['accept' => implode(',', Photo::MIME_TYPES), 'capture' => 'environment'],
            ])
            ->add('firstName', TextType::class, [
                'label' => 'defect_report.field.first_name',
                'attr' => ['autocomplete' => 'given-name'],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'defect_report.field.last_name',
                'attr' => ['autocomplete' => 'family-name'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'defect_report.field.email',
                'help' => 'defect_report.field.email_help',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('phone', TelType::class, [
                'label' => 'defect_report.field.phone',
                'required' => false,
                'attr' => ['autocomplete' => 'tel'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DefectReportData::class,
            'units' => null,
        ]);
        $resolver->setAllowedTypes('units', ['null', 'array']);
    }
}
