<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\RecordInventorySheet as RecordInventorySheetUseCase;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Inventory;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;
use App\Infrastructure\Mcp\Photo\Base64Photo;
use App\Infrastructure\Mcp\UnitArgument;

/**
 * Maps the result of the tool to the state that the sheet records, like InventorySheetData does for the form, and
 * refuses a state that no transition reaches, so that a draft can't fail at its validation (ADR 0014).
 *
 * @implements ProcessorInterface<RecordInventorySheetInput, RecordInventorySheet>
 */
final readonly class RecordInventorySheetProcessor implements ProcessorInterface
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private RecordInventorySheetUseCase $recordInventorySheet,
        private Base64Photo $base64Photo,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): RecordInventorySheet
    {
        $associationId = $this->currentMember->association()->id;
        $inventory = $this->inventoryRepository->get($associationId, new InventoryId($data->inventoryId));

        $unit = $this->unit($inventory, $data);
        $state = $this->state($inventory, $unit, $data);

        $photo = null === $data->photoBase64 ? null : $this->base64Photo->decode($data->photoBase64);
        $sheet = ($this->recordInventorySheet)(
            $associationId,
            $inventory->id,
            $unit?->id,
            ProcessingMode::Quantity === $this->mode($inventory) ? $data->quantity : null,
            $state,
            $data->comment,
            $photo,
            $data->validate,
            $this->currentMember->user(),
        );

        return new RecordInventorySheet(SheetView::fromSheet($sheet), InventoryView::fromInventory($inventory));
    }

    private function mode(Inventory $inventory): ProcessingMode
    {
        return $inventory->equipment->category->processingMode;
    }

    private function unit(Inventory $inventory, RecordInventorySheetInput $data): ?EquipmentUnit
    {
        // The other modes have no unit: the arguments of a unit are left out.
        return ProcessingMode::Pooled === $this->mode($inventory) ? UnitArgument::of($inventory->equipment, $data->unitId, $data->unitLabel, required: true) : null;
    }

    private function state(Inventory $inventory, ?EquipmentUnit $unit, RecordInventorySheetInput $data): ?EquipmentState
    {
        $current = null === $unit ? $inventory->equipment->state : $unit->state;
        $outOfService = RecordInventorySheetInput::OUT_OF_SERVICE === $data->result;
        $target = match ($this->mode($inventory)) {
            ProcessingMode::Quantity => null,
            ProcessingMode::Pooled => $outOfService ? EquipmentState::OutOfService : Inventory::presentState($unit ?? throw new \LogicException('A pooled sheet has a unit.')),
            ProcessingMode::Individual => null !== $data->state
                ? EquipmentState::from($data->state)
                : ($outOfService ? EquipmentState::OutOfService : (EquipmentState::Missing === $current ? EquipmentState::InService : $current)),
        };

        if (null !== $target && null !== $current && $target !== $current && !$current->canReach($target)) {
            throw new InvalidToolInput(\sprintf('The state "%s" cannot be reached from the current state "%s".', $target->value, $current->value));
        }

        return $target;
    }
}
