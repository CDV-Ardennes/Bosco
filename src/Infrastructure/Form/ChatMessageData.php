<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Conversation;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A message to the chatbot (ADR 0024), in a new conversation or in the conversation of the given id.
 */
final class ChatMessageData
{
    #[Assert\Uuid]
    public ?string $conversation = null;

    #[Assert\Length(max: Conversation::MESSAGE_MAX_LENGTH, normalizer: 'trim')]
    public ?string $message = null;

    #[Assert\Image(
        maxSize: '10M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/heic'],
        mimeTypesMessage: 'Send a JPEG, PNG, WebP or HEIC photo.',
    )]
    public ?UploadedFile $photo = null;

    #[Assert\IsTrue(message: 'Write a message or attach a photo.')]
    public function hasContent(): bool
    {
        return '' !== trim((string) $this->message) || null !== $this->photo;
    }
}
