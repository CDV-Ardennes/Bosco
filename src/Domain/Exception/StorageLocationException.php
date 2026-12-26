<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\StorageLocationId;

final class StorageLocationException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, StorageLocationId $id): self
    {
        return new self(\sprintf('Storage location "%s" not found in association "%s".', $id, $associationId));
    }

    public static function emptyName(): self
    {
        return new self('The name of a storage location cannot be empty.');
    }

    public static function nameTooLong(int $maxLength): self
    {
        return new self(\sprintf('The name of a storage location cannot be longer than %d characters.', $maxLength));
    }
}
