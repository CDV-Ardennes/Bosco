<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<PersonalAccessTokenData>
 */
final class PersonalAccessTokenType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, [
                'label' => 'access_token.field.label',
                'help' => 'access_token.field.label_help',
            ])
            ->add('lifetime', ChoiceType::class, [
                'label' => 'access_token.field.lifetime',
                'choices' => array_combine(
                    array_map(static fn (string $lifetime): string => 'access_token.lifetime.'.$lifetime, PersonalAccessTokenData::LIFETIMES),
                    PersonalAccessTokenData::LIFETIMES,
                ),
                'expanded' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PersonalAccessTokenData::class]);
    }
}
