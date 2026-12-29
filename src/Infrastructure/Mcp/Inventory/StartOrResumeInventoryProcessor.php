<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\StartInventory;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Mcp\CurrentMember;

/**
 * @implements ProcessorInterface<StartOrResumeInventoryInput, StartOrResumeInventory>
 */
final readonly class StartOrResumeInventoryProcessor implements ProcessorInterface
{
    public function __construct(
        private StartInventory $startInventory,
        private CurrentMember $currentMember,
        private InventoryUrl $inventoryUrl,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StartOrResumeInventory
    {
        $inventory = ($this->startInventory)(
            $this->currentMember->association()->id,
            new EquipmentId($data->equipmentId),
            $this->currentMember->user(),
        );

        return new StartOrResumeInventory(InventoryView::fromInventory($inventory, $this->inventoryUrl->of($inventory)));
    }
}
