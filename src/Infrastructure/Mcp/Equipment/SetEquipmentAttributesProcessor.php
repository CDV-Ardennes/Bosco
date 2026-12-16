<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\SetAttributeValues;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;
use App\Infrastructure\Mcp\UnitArgument;

/**
 * @implements ProcessorInterface<SetEquipmentAttributesInput, GetEquipment>
 */
final readonly class SetEquipmentAttributesProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private GetEquipmentView $view,
        private SetAttributeValues $setAttributeValues,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GetEquipment
    {
        $associationId = $this->currentMember->association()->id;
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));

        $unitId = UnitArgument::of($equipment, $data->unitId, $data->unitLabel)?->id;

        /** @var list<array{name: string, value: string|int|float|bool|null}> $rows see SetEquipmentAttributesInput::$values */
        $rows = $data->values;
        $values = [];
        foreach ($rows as $row) {
            $values[(string) $equipment->category->attributeByName($row['name'])->id] = $row['value'];
        }
        if ([] === $values) {
            throw new InvalidToolInput('Give at least one value.');
        }

        return $this->view->of(($this->setAttributeValues)($associationId, $equipment->id, $unitId, $values));
    }
}
