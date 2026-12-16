<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Infrastructure\Validator\Photo;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The message form of the chat panel (ADR 0024).
 *
 * @extends AbstractType<ChatMessageData>
 */
final class ChatMessageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('conversation', HiddenType::class)
            ->add('message', TextareaType::class, [
                'label' => 'chat.field.message',
                'required' => false,
                'attr' => ['rows' => 2, 'placeholder' => 'chat.field.message_placeholder'],
            ])
            ->add('attachment', FileType::class, [
                'label' => 'chat.field.attachment',
                'required' => false,
                'attr' => ['accept' => implode(',', [...Photo::MIME_TYPES, '.csv', 'text/csv'])],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ChatMessageData::class]);
    }
}
