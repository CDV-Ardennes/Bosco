<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\TestCase;

abstract class EquipmentUseCaseTestCase extends TestCase
{
    protected static function category(ProcessingMode $processingMode): Category
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return new Category(Association::register('Club de voile', $slugGenerator), 'Catégorie', $processingMode);
    }

    protected static function details(string $name = 'Gilets'): EquipmentDetails
    {
        return new EquipmentDetails($name, new \DateTimeImmutable('2024-03-15'));
    }
}
