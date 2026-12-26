<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The fields of AssociationEditType, plus the slug, which never changes after the creation, and the first admin.
 *
 * @extends AbstractType<AssociationData>
 */
final class AssociationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('slug', TextType::class, [
                'label' => 'admin.association.field.slug',
                'help' => 'admin.association.field.slug_help',
                'required' => false,
                // After the name, before the other fields of the parent.
                'priority' => 1,
                'attr' => ['autocapitalize' => 'none', 'spellcheck' => 'false'],
            ])
            ->add('adminEmail', EmailType::class, [
                'label' => 'admin.association.field.admin_email',
                'help' => 'member.field.email_help',
                'attr' => ['autocomplete' => 'off'],
            ]);
    }

    public function getParent(): string
    {
        return AssociationEditType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AssociationData::class]);
    }
}
