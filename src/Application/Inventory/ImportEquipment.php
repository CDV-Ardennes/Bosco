<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\CategoryException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\Exception;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\StorageLocationRepository;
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
 *
 * The attribute values are given by attribute name (ADR 0027). An unknown name is a row error. A value that doesn't
 * match the type of its attribute is not an error: it goes to the notes as a line « Nom : valeur », and the result
 * lists it. In the Pooled mode, a value that every unit of a row has goes to the equipment, unless the row gives
 * another value for this attribute.
 *
 * The locations are given by name, without regard to case. A name that the association doesn't have creates a location.
 * In the Pooled mode, a location that every unit of a row has goes to the equipment too (ADR 0021).
 */
final readonly class ImportEquipment
{
    /** Half of the 500 rows of a CSV file of the chat (ADR 0024), so that such a file takes two confirmations. */
    public const int MAX_ROWS = 250;

    public function __construct(
        private CategoryRepository $categoryRepository,
        private EquipmentRepository $equipmentRepository,
        private StorageLocationRepository $storageLocationRepository,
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

        $categories = $locations = $newLocations = [];
        foreach ($this->storageLocationRepository->listByAssociation($associationId) as $location) {
            $locations[mb_strtolower($location->name)] = $location;
        }
        $equipment = $errors = $valuesInNotes = [];
        foreach ($rows as $index => $row) {
            try {
                $inNotes = [];
                $equipment[] = $this->build($associationId, $row, $categories, $locations, $newLocations, $inNotes);
                if ([] !== $inNotes) {
                    $valuesInNotes[$index] = $inNotes;
                }
            } catch (Exception $e) {
                $errors[$index] = $e->getMessage();
            }
        }

        if ([] !== $errors) {
            return new ImportEquipmentResult($equipment, $errors, false, $valuesInNotes);
        }

        $this->transactionRunner->run(function () use ($equipment, $newLocations): void {
            foreach ($newLocations as $location) {
                $this->storageLocationRepository->save($location);
            }
            foreach ($equipment as $item) {
                $this->equipmentRepository->save($item);
            }
        });

        return new ImportEquipmentResult($equipment, [], true, $valuesInNotes, $newLocations);
    }

    /**
     * @param array<string, Category>        $categories   the categories already loaded, by id
     * @param array<string, StorageLocation> $locations    the locations of the association and the new ones, by lowercase name
     * @param list<StorageLocation>          $newLocations receives the locations to create
     * @param list<ImportedValueInNotes>     $inNotes      receives the attribute values written in the notes
     */
    private function build(AssociationId $associationId, EquipmentImportRow $row, array &$categories, array &$locations, array &$newLocations, array &$inNotes): Equipment
    {
        $categoryId = new CategoryId($row->categoryId);
        $category = $categories[(string) $categoryId] ??= $this->categoryRepository->get($associationId, $categoryId);

        [$values, $notes] = self::attributeValues($category, $row->attributes, $row->notes, null, $inNotes);
        $units = [];
        foreach ($row->units as $unit) {
            $units[] = [$unit, ...self::attributeValues($category, $unit->attributes, $unit->notes, $unit->label, $inNotes)];
        }
        if (ProcessingMode::Pooled === $category->processingMode) {
            self::shareUnitValues($values, $units);
        }

        $place = [self::location($category, $row->location, $locations, $newLocations), EquipmentDetails::validLocationDetail($row->locationDetail)];
        $unitPlaces = array_map(
            static function (EquipmentImportUnit $unit) use ($category, &$locations, &$newLocations): array {
                return [self::location($category, $unit->location, $locations, $newLocations), EquipmentDetails::validLocationDetail($unit->locationDetail)];
            },
            $row->units,
        );
        [$place, $unitPlaces] = self::shareUnitPlace($place, $unitPlaces);

        $details = new EquipmentDetails(
            $row->name,
            null === $row->inventoryEntryDate ? Clock::get()->now() : self::date($row->inventoryEntryDate),
            null === $row->manufacturingYear ? null : new ManufacturingYear($row->manufacturingYear),
            $notes,
            $place[0],
            $place[1],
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
        $equipment->changeAttributeValues($values);
        foreach ($units as $index => [$unit, $unitValues, $unitNotes]) {
            // A unit with no state takes the state and the status comment of its row.
            null === $unit->state
                ? $equipment->addUnit($unit->label, $state, $unit->priceAtArrival, $unitNotes, $unit->statusComment ?? $row->statusComment, $unitValues, ...$unitPlaces[$index])
                : $equipment->addUnit($unit->label, self::state($unit->state), $unit->priceAtArrival, $unitNotes, $unit->statusComment, $unitValues, ...$unitPlaces[$index]);
        }

        return $equipment;
    }

    /**
     * Reads the values given by attribute name. A value that doesn't match the type of its attribute goes to the
     * notes, on a line of its own.
     *
     * @param array<string, mixed>       $attributes by attribute name
     * @param list<ImportedValueInNotes> $inNotes    receives the values written in the notes
     *
     * @return array{array<string, string|int|float|bool>, ?string} the valid values by attribute id, and the notes
     *
     * @throws CategoryException when the category has no attribute of a given name
     */
    private static function attributeValues(Category $category, array $attributes, ?string $notes, ?string $unitLabel, array &$inNotes): array
    {
        $values = $lines = [];
        foreach ($attributes as $name => $value) {
            $attribute = $category->attributeByName((string) $name);
            try {
                $valid = $attribute->type->validValue($value);
            } catch (ValueObjectException) {
                $text = \is_bool($value) ? ($value ? 'Oui' : 'Non') : trim(\is_scalar($value) ? (string) $value : get_debug_type($value));
                $inNotes[] = new ImportedValueInNotes($attribute->name, $text, $unitLabel);
                $lines[] = \sprintf('%s : %s', $attribute->name, $text);
                continue;
            }
            if (null !== $valid) {
                $values[(string) $attribute->id] = $valid;
            }
        }
        if ([] !== $lines) {
            $notes = implode("\n", [...(null === $notes || '' === trim($notes) ? [] : [trim($notes)]), ...$lines]);
        }

        return [$values, $notes];
    }

    /**
     * Moves to the equipment each value that every unit has, so that a unit added later shows it too. A value stays
     * on the units when the row gives another value for this attribute.
     *
     * @param array<string, string|int|float|bool>                                            $values the values of the equipment, by attribute id
     * @param list<array{EquipmentImportUnit, array<string, string|int|float|bool>, ?string}> $units  each unit, its values by attribute id, and its notes
     */
    private static function shareUnitValues(array &$values, array &$units): void
    {
        if ([] === $units) {
            return;
        }

        foreach (array_keys($units[0][1]) as $id) {
            $shared = $units[0][1][$id];
            foreach ($units as [, $unitValues]) {
                if (!\array_key_exists($id, $unitValues) || $unitValues[$id] !== $shared) {
                    continue 2;
                }
            }
            if (\array_key_exists($id, $values) && $values[$id] !== $shared) {
                continue;
            }

            $values[$id] = $shared;
            foreach ($units as $index => $unit) {
                unset($units[$index][1][$id]);
            }
        }
    }

    /**
     * Finds a location by its name, or prepares a new one, which the next rows find.
     *
     * @param array<string, StorageLocation> $locations    by lowercase name
     * @param list<StorageLocation>          $newLocations
     */
    private static function location(Category $category, ?string $name, array &$locations, array &$newLocations): ?StorageLocation
    {
        $name = trim($name ?? '');
        if ('' === $name) {
            return null;
        }

        $key = mb_strtolower($name);
        if (!isset($locations[$key])) {
            $locations[$key] = $newLocations[] = new StorageLocation($category->association, $name);
        }

        return $locations[$key];
    }

    /**
     * Moves to the equipment the location that every unit has, then the detail that every unit has, so that a unit added
     * later takes them. Each unit keeps the same effective location and detail.
     *
     * @param array{?StorageLocation, ?string}       $place      the location and the detail of the equipment
     * @param list<array{?StorageLocation, ?string}> $unitPlaces the location and the detail of each unit
     *
     * @return array{array{?StorageLocation, ?string}, list<array{?StorageLocation, ?string}>}
     */
    private static function shareUnitPlace(array $place, array $unitPlaces): array
    {
        if ([] === $unitPlaces) {
            return [$place, $unitPlaces];
        }

        [$location, $detail] = $place;
        $shared = $unitPlaces[0][0];
        // Without its own location, a unit with no detail would take the detail of the row.
        $canMove = null !== $shared
            && (null === $location || $location === $shared)
            && array_all($unitPlaces, static fn (array $unitPlace): bool => $unitPlace[0] === $shared && (null === $detail || null !== $unitPlace[1]));
        if ($canMove) {
            $location = $shared;
            $unitPlaces = array_map(static fn (array $unitPlace): array => [null, $unitPlace[1]], $unitPlaces);
        }

        $sharedDetail = $unitPlaces[0][1];
        if (null !== $sharedDetail
            && (null === $detail || $detail === $sharedDetail)
            && array_all($unitPlaces, static fn (array $unitPlace): bool => null === $unitPlace[0] && $unitPlace[1] === $sharedDetail)
        ) {
            $detail = $sharedDetail;
            $unitPlaces = array_map(static fn (): array => [null, null], $unitPlaces);
        }

        return [[$location, $detail], $unitPlaces];
    }

    private static function date(string $value): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        // createFromFormat() moves an impossible date, such as 2025-02-31, to the next month.
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw new ValueObjectException($value, 'Invalid date, expected Y-m-d');
        }

        return $date;
    }

    private static function state(string $value): EquipmentState
    {
        return EquipmentState::tryFrom($value) ?? throw new ValueObjectException($value, 'Unknown state');
    }
}
