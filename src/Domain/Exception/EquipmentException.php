<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Domain\ValueObject\ShortCode;

final class EquipmentException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, EquipmentId $id): self
    {
        return new self(\sprintf('Equipment "%s" not found in association "%s".', $id, $associationId));
    }

    public static function unitNotFound(EquipmentId $equipmentId, EquipmentUnitId $unitId): self
    {
        return new self(\sprintf('Unit "%s" not found in equipment "%s".', $unitId, $equipmentId));
    }

    public static function shortCodeNotFound(ShortCode $shortCode): self
    {
        return new self(\sprintf('No equipment has the short code "%s".', $shortCode->value));
    }

    public static function unitShortCodeNotFound(ShortCode $shortCode): self
    {
        return new self(\sprintf('No unit has the short code "%s".', $shortCode->value));
    }

    public static function emptyName(): self
    {
        return new self('The name of an equipment cannot be empty.');
    }

    public static function textTooLong(string $field, int $maxLength): self
    {
        return new self(\sprintf('The %s of an equipment cannot be longer than %d characters.', $field, $maxLength));
    }

    public static function negativePriceAtArrival(): self
    {
        return new self('The price at arrival of an equipment or a unit cannot be negative.');
    }

    public static function negativeReplacementPrice(): self
    {
        return new self('The estimated replacement price of an equipment cannot be negative.');
    }

    public static function categoryModeMismatch(ProcessingMode $expected, ProcessingMode $actual): self
    {
        return new self(\sprintf('The category has the processing mode "%s", not "%s".', $actual->value, $expected->value));
    }

    public static function wrongProcessingMode(ProcessingMode $actual, string $operation): self
    {
        return new self(\sprintf('An equipment with the processing mode "%s" does not support: %s.', $actual->value, $operation));
    }

    public static function invalidInitialState(EquipmentState $state): self
    {
        return new self(\sprintf('An equipment cannot start in the state "%s".', $state->value));
    }

    public static function transitionNotAllowed(string $transition, ?EquipmentState $from): self
    {
        return new self(\sprintf('The transition "%s" is not allowed from the state "%s".', $transition, $from?->value));
    }

    public static function stateNotReachable(EquipmentState $target, ?EquipmentState $from): self
    {
        return new self(\sprintf('No transition leads from the state "%s" to the state "%s".', $from?->value, $target->value));
    }

    public static function statusCommentNotAllowed(string $transition): self
    {
        return new self(\sprintf('The transition "%s" takes no status comment. Only send_to_maintenance and put_out_of_service take one.', $transition));
    }

    public static function statusCommentNotAllowedInState(EquipmentState $state): self
    {
        return new self(\sprintf('An equipment or a unit in the state "%s" takes no status comment. Only out_of_service and in_maintenance take one.', $state->value));
    }

    public static function invalidQuantity(): self
    {
        return new self('The quantity of an equipment must be at least 1.');
    }

    public static function invalidImportSize(int $maxRows): self
    {
        return new self(\sprintf('An import needs between 1 and %d rows.', $maxRows));
    }

    public static function emptyUnitLabel(): self
    {
        return new self('The identifier of a unit cannot be empty.');
    }

    public static function unitLabelTooLong(int $maxLength): self
    {
        return new self(\sprintf('The identifier of a unit cannot be longer than %d characters.', $maxLength));
    }

    public static function unitLabelNotFound(EquipmentId $equipmentId, string $label): self
    {
        return new self(\sprintf('No unit with the label "%s" in equipment "%s".', $label, $equipmentId));
    }

    public static function duplicateUnitLabel(): self
    {
        return new self('This equipment already has a unit with this identifier.');
    }

    public static function storageLocationOfAnotherAssociation(StorageLocationId $id): self
    {
        return new self(\sprintf('The storage location "%s" belongs to another association than the equipment.', $id));
    }

    public static function unknownAttribute(string $attributeId): self
    {
        return new self(\sprintf('The category of the equipment has no attribute "%s".', $attributeId));
    }
}
