<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\RecordInventorySheet as RecordInventorySheetUseCase;
use App\Application\Inventory\UpdateInventorySheet;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;
use App\Infrastructure\Mcp\Photo\Base64Photo;
use App\Infrastructure\Mcp\UnitArgument;

/**
 * Maps the result of the tool to the state that the sheet records, like InventorySheetData does for the form, and
 * refuses a state that no transition reaches, so that a draft can't fail at its validation (ADR 0014). A call on an item
 * that has a draft replaces this draft (ADR 0021).
 *
 * @implements ProcessorInterface<RecordInventorySheetInput, RecordInventorySheet>
 */
final readonly class RecordInventorySheetProcessor implements ProcessorInterface
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private RecordInventorySheetUseCase $recordInventorySheet,
        private UpdateInventorySheet $updateInventorySheet,
        private Base64Photo $base64Photo,
        private CurrentMember $currentMember,
        private InventoryUrl $inventoryUrl,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): RecordInventorySheet
    {
        $associationId = $this->currentMember->association()->id;
        $inventory = $this->inventoryRepository->get($associationId, new InventoryId($data->inventoryId));
        $equipment = $inventory->equipment;
        self::refuseUnusedArguments($equipment->category->processingMode, $data);

        $unit = UnitArgument::of($equipment, $data->unitId, $data->unitLabel, required: true);
        $draft = $inventory->sheetOf($unit);
        if (null !== $draft && !$draft->isDraft()) {
            // Before the state: the transition from the state that the sheet set would give another reason.
            throw InventoryException::sheetNotDraft();
        }

        $state = self::state($equipment, $unit, $data);
        $photo = null === $data->photoBase64 ? null : $this->base64Photo->decode($data->photoBase64);
        $user = $this->currentMember->user();
        $sheet = null === $draft
            ? ($this->recordInventorySheet)($associationId, $inventory->id, $unit?->id, $data->quantity, $state, $data->comment, $photo, $data->validate, $user)
            : ($this->updateInventorySheet)($associationId, $inventory->id, $draft->id, $data->quantity, $state, $data->comment, $photo, $data->validate, $user);

        return new RecordInventorySheet(SheetView::fromSheet($sheet), InventoryView::fromInventory($inventory, $this->inventoryUrl->of($inventory)));
    }

    /**
     * @throws InvalidToolInput when the processing mode doesn't use an argument, which names the argument to use instead
     */
    private static function refuseUnusedArguments(ProcessingMode $processingMode, RecordInventorySheetInput $data): void
    {
        [$equipment, $unused, $instead] = match ($processingMode) {
            ProcessingMode::Pooled => ['A pooled equipment', ['state' => $data->state, 'quantity' => $data->quantity], '"result"'],
            ProcessingMode::Individual => ['An individual equipment', ['unitId' => $data->unitId, 'unitLabel' => $data->unitLabel, 'quantity' => $data->quantity], '"result" or "state"'],
            ProcessingMode::Quantity => ['A quantity equipment', ['unitId' => $data->unitId, 'unitLabel' => $data->unitLabel, 'result' => $data->result, 'state' => $data->state], '"quantity"'],
        };
        foreach ($unused as $name => $value) {
            if (null !== $value) {
                throw new InvalidToolInput(\sprintf('%s does not use "%s". Use %s instead.', $equipment, $name, $instead));
            }
        }

        if (null !== $data->unitId && null !== $data->unitLabel) {
            throw new InvalidToolInput('Give "unitId" or "unitLabel", not both.');
        }
        if (null !== $data->result && null !== $data->state) {
            throw new InvalidToolInput('Give "result" or "state", not both.');
        }
        if (ProcessingMode::Quantity === $processingMode && null === $data->quantity) {
            throw new InvalidToolInput('A quantity equipment needs the counted "quantity".');
        }
    }

    /**
     * @return EquipmentState|null null for the Quantity mode
     */
    private static function state(Equipment $equipment, ?EquipmentUnit $unit, RecordInventorySheetInput $data): ?EquipmentState
    {
        $current = null === $unit ? $equipment->state : $unit->state;
        if (null === $current || ProcessingMode::Quantity === $equipment->category->processingMode) {
            return null;
        }

        $target = null !== $data->state ? EquipmentState::from($data->state) : match ($data->result) {
            RecordInventorySheetInput::OUT_OF_SERVICE => EquipmentState::OutOfService,
            RecordInventorySheetInput::MISSING => EquipmentState::Missing,
            default => EquipmentState::Missing === $current ? EquipmentState::InService : $current,
        };
        if ($target !== $current && !$current->canReach($target)) {
            throw new InvalidToolInput(\sprintf('The state "%s" cannot be reached from the current state "%s".', $target->value, $current->value));
        }

        return $target;
    }
}
