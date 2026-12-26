<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Slug;

final class AssociationException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $id): self
    {
        return new self(\sprintf('Association "%s" not found.', $id));
    }

    public static function notFoundBySlug(Slug $slug): self
    {
        return new self(\sprintf('Association with slug "%s" not found.', $slug->value));
    }

    public static function deactivated(AssociationId $id): self
    {
        return new self(\sprintf('Association "%s" is deactivated.', $id));
    }

    public static function emptyName(): self
    {
        return new self('The name of an association cannot be empty.');
    }

    public static function negativeChatTokenQuota(): self
    {
        return new self('The chatbot token quota of an association cannot be negative.');
    }
}
