<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\MaintenanceOperation;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Plans an operation. The default equipment has the Individual mode. "unit" is used for a pooled equipment only.
 *
 * @extends PersistentObjectFactory<MaintenanceOperation>
 */
final class MaintenanceOperationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return MaintenanceOperation::class;
    }

    protected function defaults(): array
    {
        return [
            'equipment' => EquipmentFactory::new()->individual(),
            'unit' => null,
            'name' => self::faker()->randomElement(['Vidange moteur', 'Bougies', 'Graissage direction', 'Filtre à huile']),
            'date' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('-1 month', '+6 months')),
            'note' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): MaintenanceOperation {
            \assert($attributes['equipment'] instanceof Equipment);
            \assert(null === $attributes['unit'] || $attributes['unit'] instanceof EquipmentUnit);
            \assert(\is_string($attributes['name']));
            \assert($attributes['date'] instanceof \DateTimeImmutable);
            \assert(null === $attributes['note'] || \is_string($attributes['note']));

            return MaintenanceOperation::plan($attributes['equipment'], $attributes['unit'], $attributes['name'], $attributes['date'], $attributes['note']);
        });
    }
}
