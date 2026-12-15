<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\Exception;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\YearlyDecrease;
use Symfony\Component\Clock\Clock;

/**
 * Creates several pieces of equipment at once, for the MCP tool import_equipment (ADR 0021). The import is all or
 * nothing: every row is built and checked first, and nothing is saved when a row has an error.
 */
final readonly class ImportEquipment
{
    /** Half of the 500 rows of a CSV file of the chat (ADR 0024), so that such a file takes two confirmations. */
    public const int MAX_ROWS = 250;

    public function __construct(
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private TransactionRunner $transactionRunner,
    ) {
    }

    /**
     * @param list<EquipmentImportRow> $rows
     *
     * @throws EquipmentException when there is no row, or more than MAX_ROWS
     */
    public function __invoke(AssociationId $associationId, array $rows): ImportEquipmentResult
    {
        if ([] === $rows || \count($rows) > self::MAX_ROWS) {
            throw EquipmentException::invalidImportSize(self::MAX_ROWS);
        }

        $categories = [];
        $equipment = $errors = [];
        foreach ($rows as $index => $row) {
            try {
                $equipment[] = $this->build($associationId, $row, $categories);
            } catch (Exception $e) {
                $errors[$index] = $e->getMessage();
            }
        }

        if ([] !== $errors) {
            return new ImportEquipmentResult($equipment, $errors, false);
        }

        $this->transactionRunner->run(function () use ($equipment): void {
            foreach ($equipment as $item) {
                $this->equipmentRepository->save($item);
            }
        });

        return new ImportEquipmentResult($equipment, [], true);
    }

    /**
     * @param array<string, Category> $categories the categories already loaded, by id
     */
    private function build(AssociationId $associationId, EquipmentImportRow $row, array &$categories): Equipment
    {
        $categoryId = new CategoryId($row->categoryId);
        $category = $categories[(string) $categoryId] ??= $this->categoryRepository->get($associationId, $categoryId);

        $details = new EquipmentDetails(
            $row->name,
            null === $row->inventoryEntryDate ? Clock::get()->now() : self::date($row->inventoryEntryDate),
            null === $row->manufacturingYear ? null : new ManufacturingYear($row->manufacturingYear),
            $row->notes,
            $row->location,
            $row->internalReference,
            $row->priceAtArrival,
            null === $row->yearlyDecrease ? null : new YearlyDecrease($row->yearlyDecrease),
            $row->estimatedReplacementPrice,
        );
        $state = null === $row->state ? EquipmentState::InService : self::state($row->state);

        $equipment = match ($category->processingMode) {
            ProcessingMode::Quantity => Equipment::quantity($category, $details, $row->quantity ?? throw EquipmentException::invalidQuantity(), $state, $row->statusComment),
            ProcessingMode::Pooled => Equipment::pooled($category, $details),
            ProcessingMode::Individual => Equipment::individual($category, $details, $row->serialNumber, $state, $row->statusComment),
        };
        foreach ($row->units as $unit) {
            // A unit with no state takes the state and the status comment of its row.
            null === $unit->state
                ? $equipment->addUnit($unit->label, $state, $unit->priceAtArrival, $unit->notes, $unit->statusComment ?? $row->statusComment)
                : $equipment->addUnit($unit->label, self::state($unit->state), $unit->priceAtArrival, $unit->notes, $unit->statusComment);
        }

        return $equipment;
    }

    private static function date(string $value): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: throw new ValueObjectException($value, 'Invalid date, expected Y-m-d');
    }

    private static function state(string $value): EquipmentState
    {
        return EquipmentState::tryFrom($value) ?? throw new ValueObjectException($value, 'Unknown state');
    }
}
