<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\NotificationId;

final class NotificationException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, NotificationId $id): self
    {
        return new self(\sprintf('Notification "%s" not found in association "%s".', $id, $associationId));
    }
}
