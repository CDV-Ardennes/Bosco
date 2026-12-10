<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    protected function defaults(): array
    {
        return [
            'association' => AssociationFactory::new(),
            'name' => self::faker()->unique()->words(2, true),
            'processingMode' => self::faker()->randomElement(ProcessingMode::cases()),
            'description' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Category {
            \assert($attributes['association'] instanceof Association);
            \assert(\is_string($attributes['name']));
            \assert($attributes['processingMode'] instanceof ProcessingMode);
            \assert(null === $attributes['description'] || \is_string($attributes['description']));

            return new Category(
                $attributes['association'],
                $attributes['name'],
                $attributes['processingMode'],
                $attributes['description'],
            );
        });
    }
}
