<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\User;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Records a maintenance. The default equipment has the Individual mode, and the default performer is a typed name.
 * "operations" are the extra operations, as [name, remark, cost in euro cents] lists. "plannedOperations" are planned
 * operations of the same item, done with no remark and no cost.
 *
 * @extends PersistentObjectFactory<Maintenance>
 */
final class MaintenanceFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Maintenance::class;
    }

    protected function defaults(): array
    {
        return [
            'equipment' => EquipmentFactory::new()->individual(),
            'unit' => null,
            // From the clock of the app, which refuses a date after today: a test can set the clock before the real day.
            'date' => Clock::get()->now()->modify(\sprintf('-%d days', self::faker()->numberBetween(1, 365))),
            'performer' => null,
            'performerName' => self::faker()->name(),
            'comment' => null,
            'plannedOperations' => [],
            'operations' => [['Vidange moteur', null, 2800]],
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Maintenance {
            \assert($attributes['equipment'] instanceof Equipment);
            \assert(null === $attributes['unit'] || $attributes['unit'] instanceof EquipmentUnit);
            \assert($attributes['date'] instanceof \DateTimeImmutable);
            \assert(null === $attributes['performer'] || $attributes['performer'] instanceof User);
            \assert(null === $attributes['comment'] || \is_string($attributes['comment']));
            \assert(\is_array($attributes['plannedOperations']));
            \assert(\is_array($attributes['operations']));

            $planned = [];
            foreach ($attributes['plannedOperations'] as $operation) {
                \assert($operation instanceof MaintenanceOperation);
                $planned[] = ['operation' => $operation, 'remark' => $operation->remark, 'cost' => null];
            }
            $extra = [];
            foreach ($attributes['operations'] as $operation) {
                \assert(\is_array($operation) && 3 === \count($operation));
                [$name, $remark, $cost] = array_values($operation);
                \assert(\is_string($name) && (null === $remark || \is_string($remark)) && (null === $cost || \is_int($cost)));
                $extra[] = new PerformedOperation($name, $remark, $cost);
            }

            return Maintenance::record(
                $attributes['equipment'],
                $attributes['unit'],
                $attributes['date'],
                null !== $attributes['performer'] ? Performer::member($attributes['performer']) : Performer::named(\is_string($attributes['performerName']) ? $attributes['performerName'] : ''),
                $attributes['comment'],
                $planned,
                $extra,
            );
        });
    }
}
