<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\DefectReportException;

/**
 * The person who reports a defect. This person can be a visitor without an account (ADR 0017).
 *
 * Text values are trimmed, and an empty phone number becomes null.
 */
final readonly class Reporter
{
    public const int NAME_MAX_LENGTH = 100;
    public const int PHONE_MAX_LENGTH = 30;

    public private(set) string $firstName;
    public private(set) string $lastName;
    public private(set) ?string $phone;

    public function __construct(
        string $firstName,
        string $lastName,
        public private(set) Email $email,
        ?string $phone = null,
    ) {
        $this->firstName = self::requiredText($firstName, 'first name', self::NAME_MAX_LENGTH);
        $this->lastName = self::requiredText($lastName, 'last name', self::NAME_MAX_LENGTH);

        $phone = trim($phone ?? '');
        if (mb_strlen($phone) > self::PHONE_MAX_LENGTH) {
            throw DefectReportException::textTooLong('phone number', self::PHONE_MAX_LENGTH);
        }
        $this->phone = '' === $phone ? null : $phone;
    }

    private static function requiredText(string $value, string $field, int $maxLength): string
    {
        $value = trim($value);
        if ('' === $value) {
            throw DefectReportException::emptyText($field);
        }
        if (mb_strlen($value) > $maxLength) {
            throw DefectReportException::textTooLong($field, $maxLength);
        }

        return $value;
    }
}
