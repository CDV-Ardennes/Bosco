<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use App\Domain\Model\Equipment;
use App\Domain\Repository\InventoryRepository;

/**
 * Builds the view of get_equipment, that the tools which change an equipment also return.
 */
final readonly class GetEquipmentView
{
    public function __construct(private InventoryRepository $inventoryRepository)
    {
    }

    public function of(Equipment $equipment): GetEquipment
    {
        $inventory = $this->inventoryRepository->findInProgress($equipment->association->id, $equipment->id);

        return GetEquipment::fromEquipment($equipment, null === $inventory ? null : (string) $inventory->id);
    }
}
