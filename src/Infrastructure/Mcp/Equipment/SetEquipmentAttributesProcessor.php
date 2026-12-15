<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\SetAttributeValues;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;

/**
 * @implements ProcessorInterface<SetEquipmentAttributesInput, GetEquipment>
 */
final readonly class SetEquipmentAttributesProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private InventoryRepository $inventoryRepository,
        private SetAttributeValues $setAttributeValues,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GetEquipment
    {
        $associationId = $this->currentMember->association()->id;
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));

        $unitId = null;
        if (null !== $data->unitId || null !== $data->unitLabel) {
            if (ProcessingMode::Pooled !== $equipment->category->processingMode) {
                throw new InvalidToolInput('Only a pooled equipment has units. Leave out unitId and unitLabel.');
            }
            $unitId = null !== $data->unitId ? new EquipmentUnitId($data->unitId) : $equipment->unitByLabel((string) $data->unitLabel)->id;
        }

        /** @var list<array{name: string, value: string|int|float|bool|null}> $rows see SetEquipmentAttributesInput::$values */
        $rows = $data->values;
        $values = [];
        foreach ($rows as $row) {
            $values[(string) $equipment->category->attributeByName($row['name'])->id] = $row['value'];
        }
        if ([] === $values) {
            throw new InvalidToolInput('Give at least one value.');
        }

        ($this->setAttributeValues)($associationId, $equipment->id, $unitId, $values);
        $inventory = $this->inventoryRepository->findInProgress($associationId, $equipment->id);

        return GetEquipment::fromEquipment($this->equipmentRepository->get($associationId, $equipment->id), null === $inventory ? null : (string) $inventory->id);
    }
}
