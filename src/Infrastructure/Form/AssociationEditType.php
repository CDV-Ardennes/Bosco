<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<AssociationEditData>
 */
final class AssociationEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'admin.association.field.name',
                'priority' => 2,
            ])
            ->add('rna', TextType::class, [
                'label' => 'admin.association.field.rna',
                'help' => 'admin.association.field.rna_help',
                'required' => false,
            ])
            ->add('siret', TextType::class, [
                'label' => 'admin.association.field.siret',
                'help' => 'admin.association.field.siret_help',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AssociationEditData::class]);
    }
}
