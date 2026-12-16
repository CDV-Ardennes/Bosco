<?php
declare(strict_types=1);

namespace App\Domain\Exception;

final class ContactMessageException extends \DomainException implements Exception
{
    public static function emptyText(string $field): self
    {
        return new self(\sprintf('The %s of a contact message cannot be empty.', $field));
    }

    public static function textTooLong(string $field, int $maxLength): self
    {
        return new self(\sprintf('The %s of a contact message cannot be longer than %d characters.', $field, $maxLength));
    }
}
