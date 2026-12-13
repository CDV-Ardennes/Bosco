<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\DefectReport;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Reporter;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Submits a pending defect report. The default equipment has the Individual mode. "unit" is used for a pooled
 * equipment only.
 *
 * @extends PersistentObjectFactory<DefectReport>
 */
final class DefectReportFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return DefectReport::class;
    }

    protected function defaults(): array
    {
        return [
            'equipment' => EquipmentFactory::new()->individual(),
            'unit' => null,
            'title' => self::faker()->sentence(4),
            'description' => self::faker()->paragraph(),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'email' => self::faker()->safeEmail(),
            'phone' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): DefectReport {
            \assert($attributes['equipment'] instanceof Equipment);
            \assert(null === $attributes['unit'] || $attributes['unit'] instanceof EquipmentUnit);
            \assert(\is_string($attributes['title']));
            \assert(\is_string($attributes['description']));
            \assert(\is_string($attributes['firstName']));
            \assert(\is_string($attributes['lastName']));
            \assert(\is_string($attributes['email']));
            \assert(null === $attributes['phone'] || \is_string($attributes['phone']));

            return DefectReport::submit(
                $attributes['equipment'],
                $attributes['unit'],
                $attributes['title'],
                $attributes['description'],
                new Reporter($attributes['firstName'], $attributes['lastName'], new Email($attributes['email']), $attributes['phone']),
            );
        });
    }
}
