<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;

final class InventoryException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, InventoryId $id): self
    {
        return new self(\sprintf('Inventory "%s" not found in association "%s".', $id, $associationId));
    }

    public static function sheetNotFound(InventoryId $inventoryId, InventorySheetId $sheetId): self
    {
        return new self(\sprintf('Sheet "%s" not found in inventory "%s".', $sheetId, $inventoryId));
    }

    public static function equipmentDecommissioned(): self
    {
        return new self('A decommissioned equipment cannot be inventoried.');
    }

    public static function nothingToInventory(): self
    {
        return new self('The equipment has no unit to inventory.');
    }

    public static function closed(): self
    {
        return new self('The inventory is closed.');
    }

    public static function draftsRemain(): self
    {
        return new self('The inventory cannot be closed while a sheet is a draft.');
    }

    public static function sheetNotDraft(): self
    {
        return new self('A validated sheet cannot change.');
    }

    public static function alreadyInventoried(): self
    {
        return new self('This item already has a sheet in the inventory.');
    }

    public static function invalidResult(ProcessingMode $processingMode): self
    {
        return new self(\sprintf('The result of the sheet does not match the processing mode "%s".', $processingMode->value));
    }

    public static function unitNotInventoried(): self
    {
        return new self('This unit is not part of the inventory.');
    }

    public static function unitResultNotAllowed(EquipmentState $state): self
    {
        return new self(\sprintf('A unit sheet cannot set the state "%s".', $state->value));
    }
}
