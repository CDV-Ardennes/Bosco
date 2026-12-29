<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\ValidateInventorySheet as ValidateInventorySheetUseCase;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Infrastructure\Mcp\CurrentMember;

/**
 * @implements ProcessorInterface<ValidateInventorySheetInput, ValidateInventorySheet>
 */
final readonly class ValidateInventorySheetProcessor implements ProcessorInterface
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private ValidateInventorySheetUseCase $validateInventorySheet,
        private CurrentMember $currentMember,
        private InventoryUrl $inventoryUrl,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ValidateInventorySheet
    {
        $associationId = $this->currentMember->association()->id;
        $inventoryId = new InventoryId($data->inventoryId);
        $sheet = ($this->validateInventorySheet)($associationId, $inventoryId, new InventorySheetId($data->sheetId), $this->currentMember->user());

        $inventory = $this->inventoryRepository->get($associationId, $inventoryId);

        return new ValidateInventorySheet(SheetView::fromSheet($sheet), InventoryView::fromInventory($inventory, $this->inventoryUrl->of($inventory)));
    }
}
