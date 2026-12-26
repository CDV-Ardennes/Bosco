<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\EquipmentImportRow;
use App\Application\Inventory\EquipmentImportUnit;
use App\Application\Inventory\ImportedValueInNotes;
use App\Application\Inventory\ImportEquipment as ImportEquipmentUseCase;
use App\Domain\Model\StorageLocation;
use App\Infrastructure\Mcp\CurrentMember;

/**
 * @implements ProcessorInterface<ImportEquipmentInput, ImportEquipment>
 */
final readonly class ImportEquipmentProcessor implements ProcessorInterface
{
    private const array FIELDS = [
        'categoryId', 'name', 'inventoryEntryDate', 'state', 'statusComment', 'quantity', 'serialNumber', 'units',
        'location', 'locationDetail', 'internalReference', 'notes', 'priceAtArrival', 'manufacturingYear', 'yearlyDecrease',
        'estimatedReplacementPrice', 'attributes',
    ];
    private const array UNIT_FIELDS = ['label', 'state', 'notes', 'priceAtArrival', 'statusComment', 'attributes', 'location', 'locationDetail'];

    public function __construct(
        private ImportEquipmentUseCase $importEquipment,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ImportEquipment
    {
        /** @var list<array<string, mixed>> $rows see ImportEquipmentInput::$rows */
        $rows = $data->rows;

        $result = ($this->importEquipment)(
            $this->currentMember->association()->id,
            array_map(self::row(...), $rows),
        );

        return new ImportEquipment(
            $result->saved,
            array_map(EquipmentSummary::fromEquipment(...), $result->equipment),
            array_map(static fn (int $row, string $message): ImportRowError => new ImportRowError($row, $message), array_keys($result->errors), array_values($result->errors)),
            array_merge(...array_map(
                static fn (int $row, array $values): array => array_map(static fn (ImportedValueInNotes $value): ImportValueInNotes => new ImportValueInNotes($row, $value->unitLabel, $value->attribute, $value->value), $values),
                array_keys($result->valuesInNotes),
                array_values($result->valuesInNotes),
            )),
            array_map(static fn (StorageLocation $location): string => $location->name, $result->createdLocations),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): EquipmentImportRow
    {
        $row = array_intersect_key($row, array_flip(self::FIELDS));
        /** @var list<array<string, mixed>> $units */
        $units = $row['units'] ?? [];
        $row['units'] = array_map(self::unit(...), $units);
        $row['attributes'] ??= [];
        // The JSON number becomes the text that YearlyDecrease parses, so that a third decimal is still refused.
        if (\is_int($row['yearlyDecrease'] ?? null) || \is_float($row['yearlyDecrease'] ?? null)) {
            $row['yearlyDecrease'] = (string) $row['yearlyDecrease'];
        }

        // @phpstan-ignore argument.type (the JSON schema of the tool has checked the type of each field)
        return new EquipmentImportRow(...$row);
    }

    /**
     * @param array<string, mixed> $unit
     */
    private static function unit(array $unit): EquipmentImportUnit
    {
        $unit = array_intersect_key($unit, array_flip(self::UNIT_FIELDS));
        $unit['attributes'] ??= [];

        // @phpstan-ignore argument.type (the JSON schema of the tool has checked the type of each field)
        return new EquipmentImportUnit(...$unit);
    }
}
