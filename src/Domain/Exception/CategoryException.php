<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

final class CategoryException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, CategoryId $id): self
    {
        return new self(\sprintf('Category "%s" not found in association "%s".', $id, $associationId));
    }

    public static function emptyName(): self
    {
        return new self('The name of a category cannot be empty.');
    }

    public static function nameTooLong(int $maxLength): self
    {
        return new self(\sprintf('The name of a category cannot be longer than %d characters.', $maxLength));
    }

    public static function processingModeLocked(): self
    {
        return new self('The processing mode of a category that has equipment cannot change.');
    }
}
