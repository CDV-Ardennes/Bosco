<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Application\Chat\CsvFile;
use App\Domain\Model\Conversation;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A message to the chatbot (ADR 0024), in a new conversation or in the conversation of the given id. The attachment is
 * a photo, or a CSV file for an admin.
 */
final class ChatMessageData
{
    public const array PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic'];
    public const array CSV_TYPES = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'];

    #[Assert\Uuid]
    public ?string $conversation = null;

    #[Assert\Length(max: Conversation::MESSAGE_MAX_LENGTH, normalizer: 'trim')]
    public ?string $message = null;

    #[Assert\File(
        maxSize: '10M',
        mimeTypes: [...self::PHOTO_TYPES, ...self::CSV_TYPES],
        mimeTypesMessage: 'Send a JPEG, PNG, WebP or HEIC photo, or a CSV file.',
    )]
    public ?UploadedFile $attachment = null;

    #[Assert\IsTrue(message: 'Write a message or attach a file.')]
    public function hasContent(): bool
    {
        return '' !== trim((string) $this->message) || null !== $this->attachment;
    }

    /**
     * A spreadsheet saved as CSV gets one of these types, or the .csv extension.
     */
    public function isCsv(): bool
    {
        return null !== $this->attachment
            && (\in_array($this->attachment->getMimeType(), self::CSV_TYPES, true) || 'csv' === strtolower($this->attachment->getClientOriginalExtension()));
    }

    #[Assert\Callback]
    public function validateCsvSize(ExecutionContextInterface $context): void
    {
        if ($this->isCsv() && (int) $this->attachment?->getSize() > CsvFile::MAX_BYTES) {
            $context->buildViolation('A CSV file cannot be larger than 1 MB.')
                ->atPath('attachment')
                ->addViolation();
        }
    }
}
