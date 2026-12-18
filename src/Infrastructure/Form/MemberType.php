<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Role;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<MemberData>
 */
final class MemberType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'member.field.email',
                'help' => 'member.field.email_help',
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('role', EnumType::class, self::roleOptions());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MemberData::class]);
    }

    /**
     * The options of the role field, shared with MemberRoleType.
     *
     * @return array<string, mixed>
     */
    public static function roleOptions(): array
    {
        return [
            'class' => Role::class,
            'choices' => MemberRoleData::ROLES,
            'label' => 'member.field.role',
            'choice_label' => static fn (Role $role): string => 'member.role.'.$role->value,
            'expanded' => true,
        ];
    }
}
