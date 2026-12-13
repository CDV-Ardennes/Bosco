<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\User;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Starts an inventory session, with no sheet. The default equipment has the Quantity mode.
 *
 * @extends PersistentObjectFactory<Inventory>
 */
final class InventoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Inventory::class;
    }

    protected function defaults(): array
    {
        return [
            'equipment' => EquipmentFactory::new()->quantity(),
            'startedBy' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Inventory {
            \assert($attributes['equipment'] instanceof Equipment);
            \assert(null === $attributes['startedBy'] || $attributes['startedBy'] instanceof User);

            return Inventory::start($attributes['equipment'], $attributes['startedBy']);
        });
    }
}
