<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ContactMessageException;
use App\Domain\Model\ContactSubject;

/**
 * A message sent to the team of Bosco through the contact form (ADR 0031). It is sent by email and never stored.
 *
 * Text values are trimmed, and an empty association name becomes null.
 */
final readonly class ContactMessage
{
    public const int NAME_MAX_LENGTH = 100;
    public const int ASSOCIATION_MAX_LENGTH = 150;
    public const int MESSAGE_MAX_LENGTH = 5000;

    public private(set) string $name;
    public private(set) ?string $association;
    public private(set) string $message;

    public function __construct(
        string $name,
        public private(set) Email $email,
        public private(set) ContactSubject $subject,
        ?string $association,
        string $message,
        public private(set) \DateTimeImmutable $sentAt,
    ) {
        $this->name = self::requiredText($name, 'name', self::NAME_MAX_LENGTH);
        $this->message = self::requiredText($message, 'message', self::MESSAGE_MAX_LENGTH);

        $association = trim($association ?? '');
        if (mb_strlen($association) > self::ASSOCIATION_MAX_LENGTH) {
            throw ContactMessageException::textTooLong('association name', self::ASSOCIATION_MAX_LENGTH);
        }
        $this->association = '' === $association ? null : $association;
    }

    private static function requiredText(string $value, string $field, int $maxLength): string
    {
        $value = trim($value);
        if ('' === $value) {
            throw ContactMessageException::emptyText($field);
        }
        if (mb_strlen($value) > $maxLength) {
            throw ContactMessageException::textTooLong($field, $maxLength);
        }

        return $value;
    }
}
