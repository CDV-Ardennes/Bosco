<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\ContactSubject;
use MeteoConcept\HCaptchaBundle\Form\HCaptchaType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The contact form of the platform (ADR 0031). The hCaptcha field checks the challenge on the server.
 *
 * @extends AbstractType<ContactData>
 */
final class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'contact.field.name',
                'attr' => ['autocomplete' => 'name'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'contact.field.email',
                'help' => 'contact.field.email_help',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('subject', EnumType::class, [
                'class' => ContactSubject::class,
                'label' => 'contact.field.subject',
                'choice_label' => static fn (ContactSubject $subject): string => 'contact.subject.'.$subject->value,
                'expanded' => true,
            ])
            ->add('association', TextType::class, [
                'label' => 'contact.field.association',
                'required' => false,
                'attr' => ['autocomplete' => 'organization'],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'contact.field.message',
                'attr' => ['rows' => 8],
            ])
            ->add('captcha', HCaptchaType::class, [
                'label' => 'contact.field.captcha',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ContactData::class,
        ]);
    }
}
