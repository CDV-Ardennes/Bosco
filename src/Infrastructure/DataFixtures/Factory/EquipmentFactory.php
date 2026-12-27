<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\YearlyDecrease;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates an equipment with the named constructor of the processing mode of its category. quantity(), pooled() and
 * individual() give a category of that mode. "quantity" is used by the Quantity mode, "serialNumber" by the
 * Individual mode, "unitLabels" by the Pooled mode, and "state" by the modes that have a state on the equipment.
 * "attributeValues" ([attribute name => value]) and "unitAttributeValues" ([unit label => [attribute name => value]])
 * set the values of the custom attributes of the category. "unitLocations" ([unit label => StorageLocation]) and
 * "unitLocationDetails" ([unit label => detail]) set the places of the units that have their own.
 *
 * @extends PersistentObjectFactory<Equipment>
 */
final class EquipmentFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Equipment::class;
    }

    public function quantity(): static
    {
        return $this->withMode(ProcessingMode::Quantity);
    }

    public function pooled(): static
    {
        return $this->withMode(ProcessingMode::Pooled);
    }

    public function individual(): static
    {
        return $this->withMode(ProcessingMode::Individual);
    }

    protected function defaults(): array
    {
        return [
            'category' => CategoryFactory::new(),
            'name' => self::faker()->words(2, true),
            'inventoryEntryDate' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('-10 years', '-1 day')),
            'manufacturingYear' => null,
            'notes' => null,
            'storageLocation' => null,
            'locationDetail' => null,
            'internalReference' => null,
            'priceAtArrival' => null,
            'yearlyDecrease' => null,
            'estimatedReplacementPrice' => null,
            'state' => EquipmentState::InService,
            'quantity' => 10,
            'serialNumber' => null,
            'unitLabels' => [],
            'attributeValues' => [],
            'unitAttributeValues' => [],
            'unitLocations' => [],
            'unitLocationDetails' => [],
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Equipment {
            \assert($attributes['category'] instanceof Category);
            \assert(\is_string($attributes['name']));
            \assert($attributes['inventoryEntryDate'] instanceof \DateTimeImmutable);
            \assert(null === $attributes['manufacturingYear'] || \is_string($attributes['manufacturingYear']));
            \assert(null === $attributes['notes'] || \is_string($attributes['notes']));
            \assert(null === $attributes['storageLocation'] || $attributes['storageLocation'] instanceof StorageLocation);
            \assert(null === $attributes['locationDetail'] || \is_string($attributes['locationDetail']));
            \assert(null === $attributes['internalReference'] || \is_string($attributes['internalReference']));
            \assert(null === $attributes['priceAtArrival'] || \is_int($attributes['priceAtArrival']));
            \assert(null === $attributes['yearlyDecrease'] || \is_string($attributes['yearlyDecrease']));
            \assert(null === $attributes['estimatedReplacementPrice'] || \is_int($attributes['estimatedReplacementPrice']));
            \assert($attributes['state'] instanceof EquipmentState);
            \assert(\is_int($attributes['quantity']));
            \assert(null === $attributes['serialNumber'] || \is_string($attributes['serialNumber']));
            \assert(\is_array($attributes['unitLabels']));
            \assert(\is_array($attributes['attributeValues']));
            \assert(\is_array($attributes['unitAttributeValues']));
            \assert(\is_array($attributes['unitLocations']));
            \assert(\is_array($attributes['unitLocationDetails']));

            $details = new EquipmentDetails(
                $attributes['name'],
                $attributes['inventoryEntryDate'],
                null === $attributes['manufacturingYear'] ? null : new ManufacturingYear($attributes['manufacturingYear']),
                $attributes['notes'],
                $attributes['storageLocation'],
                $attributes['locationDetail'],
                $attributes['internalReference'],
                $attributes['priceAtArrival'],
                null === $attributes['yearlyDecrease'] ? null : new YearlyDecrease($attributes['yearlyDecrease']),
                $attributes['estimatedReplacementPrice'],
            );
            $category = $attributes['category'];

            $equipment = match ($category->processingMode) {
                ProcessingMode::Quantity => Equipment::quantity($category, $details, $attributes['quantity'], $attributes['state']),
                ProcessingMode::Pooled => Equipment::pooled($category, $details),
                ProcessingMode::Individual => Equipment::individual($category, $details, $attributes['serialNumber'], $attributes['state']),
            };

            $byId = static function (array $values) use ($category): array {
                $byId = [];
                foreach ($values as $name => $value) {
                    $byId[(string) $category->attributeByName((string) $name)->id] = $value;
                }

                return $byId;
            };
            $equipment->changeAttributeValues($byId($attributes['attributeValues']));

            foreach ($attributes['unitLabels'] as $label) {
                \assert(\is_string($label));
                $unitValues = $attributes['unitAttributeValues'][$label] ?? [];
                \assert(\is_array($unitValues));
                $unitLocation = $attributes['unitLocations'][$label] ?? null;
                \assert(null === $unitLocation || $unitLocation instanceof StorageLocation);
                $unitLocationDetail = $attributes['unitLocationDetails'][$label] ?? null;
                \assert(null === $unitLocationDetail || \is_string($unitLocationDetail));
                $equipment->addUnit($label, EquipmentState::InService, attributeValues: $byId($unitValues), storageLocation: $unitLocation, locationDetail: $unitLocationDetail);
            }

            return $equipment;
        });
    }

    private function withMode(ProcessingMode $processingMode): static
    {
        return $this->with(['category' => CategoryFactory::new(['processingMode' => $processingMode])]);
    }
}
