<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\TestCase;

/**
 * The items of one association, for the tests of the maintenance (ADR 0026).
 */
abstract class MaintenanceTestCase extends TestCase
{
    protected Association $association;

    protected function setUp(): void
    {
        $this->association = self::association();
    }

    protected static function association(): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return Association::register('Club de voile', $slugGenerator);
    }

    protected function boat(string $name = 'Newmatic', ?Association $association = null): Equipment
    {
        $category = new Category($association ?? $this->association, 'Bateaux moteur', ProcessingMode::Individual);

        return Equipment::individual($category, new EquipmentDetails($name, new \DateTimeImmutable('2024-01-01')), null, EquipmentState::InService);
    }

    protected function pooled(string ...$labels): Equipment
    {
        $category = new Category($this->association, 'Gilets', ProcessingMode::Pooled);
        $equipment = Equipment::pooled($category, new EquipmentDetails('Gilets M', new \DateTimeImmutable('2024-01-01')));
        foreach ($labels as $label) {
            $equipment->addUnit($label, EquipmentState::InService);
        }

        return $equipment;
    }

    protected function member(?Association $association = null): User
    {
        return User::forAssociation($association ?? $this->association, new Email('lea@example.com'), 'Léa', 'Martin', 'hash');
    }
}
