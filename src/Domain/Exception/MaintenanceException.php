<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;

final class MaintenanceException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, MaintenanceId $id): self
    {
        return new self(\sprintf('Maintenance "%s" not found in association "%s".', $id, $associationId));
    }

    public static function operationNotFound(AssociationId $associationId, MaintenanceOperationId $id): self
    {
        return new self(\sprintf('Maintenance operation "%s" not found in association "%s".', $id, $associationId));
    }

    public static function operationNotInMaintenance(MaintenanceOperationId $id): self
    {
        return new self(\sprintf('The operation "%s" is not an operation of this maintenance.', $id));
    }

    public static function operationNotPlanned(): self
    {
        return new self('The operation is already part of a maintenance.');
    }

    public static function operationOfAnotherItem(): self
    {
        return new self('The operation targets another equipment or unit than the maintenance.');
    }

    public static function unitNotAllowed(): self
    {
        return new self('The unit does not belong to the equipment, or the equipment has no units.');
    }

    public static function dateInFuture(): self
    {
        return new self('The date of a maintenance cannot be after today.');
    }

    public static function noOperation(): self
    {
        return new self('A maintenance needs at least one operation.');
    }

    public static function performerOfAnotherAssociation(): self
    {
        return new self('The performer is not a member of the association of the equipment.');
    }

    public static function negativeCost(): self
    {
        return new self('The cost of an operation cannot be negative.');
    }

    public static function emptyText(string $field): self
    {
        return new self(\sprintf('The %s cannot be empty.', $field));
    }

    public static function textTooLong(string $field, int $maxLength): self
    {
        return new self(\sprintf('The %s cannot be longer than %d characters.', $field, $maxLength));
    }
}
