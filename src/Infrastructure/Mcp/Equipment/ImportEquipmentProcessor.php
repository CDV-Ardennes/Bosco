<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\EquipmentImportRow;
use App\Application\Inventory\ImportEquipment as ImportEquipmentUseCase;
use App\Infrastructure\Mcp\CurrentMember;

/**
 * @implements ProcessorInterface<ImportEquipmentInput, ImportEquipment>
 */
final readonly class ImportEquipmentProcessor implements ProcessorInterface
{
    private const array FIELDS = [
        'categoryId', 'name', 'inventoryEntryDate', 'state', 'quantity', 'serialNumber', 'unitLabels', 'location',
        'internalReference', 'notes', 'priceAtArrival', 'manufacturingYear', 'yearlyDecrease', 'estimatedReplacementPrice',
    ];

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
            $data->dryRun,
        );

        return new ImportEquipment(
            $result->saved,
            $data->dryRun,
            array_map(EquipmentSummary::fromEquipment(...), $result->equipment),
            array_map(static fn (int $row, string $message): ImportRowError => new ImportRowError($row, $message), array_keys($result->errors), array_values($result->errors)),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): EquipmentImportRow
    {
        $row = array_intersect_key($row, array_flip(self::FIELDS));
        $row['unitLabels'] ??= [];
        // The JSON number becomes the text that YearlyDecrease parses, so that a third decimal is still refused.
        if (\is_int($row['yearlyDecrease'] ?? null) || \is_float($row['yearlyDecrease'] ?? null)) {
            $row['yearlyDecrease'] = (string) $row['yearlyDecrease'];
        }

        // @phpstan-ignore argument.type (the JSON schema of the tool has checked the type of each field)
        return new EquipmentImportRow(...$row);
    }
}
