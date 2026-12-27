<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Association;
use App\Domain\Model\StorageLocation;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<StorageLocation>
 */
final class StorageLocationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return StorageLocation::class;
    }

    protected function defaults(): array
    {
        return [
            'association' => AssociationFactory::new(),
            'name' => self::faker()->unique()->words(2, true),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): StorageLocation {
            \assert($attributes['association'] instanceof Association);
            \assert(\is_string($attributes['name']));

            return new StorageLocation($attributes['association'], $attributes['name']);
        });
    }
}
