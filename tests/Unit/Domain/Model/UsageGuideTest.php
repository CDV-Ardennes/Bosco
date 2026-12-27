<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\UsageGuideText;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The usage guide of an equipment and its text (ADR 0037).
 */
#[CoversClass(Equipment::class)]
#[CoversClass(UsageGuideText::class)]
final class UsageGuideTest extends TestCase
{
    private Equipment $equipment;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $category = new Category(Association::register('Club de voile', $slugGenerator), 'Bateaux', ProcessingMode::Pooled);
        $this->equipment = Equipment::pooled($category, new EquipmentDetails('Laser', new \DateTimeImmutable('2024-03-15')));
    }

    public function testEachGuideHasItsOwnPathInTheDirectoryOfTheEquipment(): void
    {
        $path = $this->equipment->newUsageGuidePath();

        self::assertSame($this->equipment->association->id.'/'.$this->equipment->id, $this->equipment->usageGuideDirectory());
        self::assertStringStartsWith($this->equipment->usageGuideDirectory().'/', $path);
        self::assertStringEndsWith('.pdf', $path);
        self::assertNotSame($path, $this->equipment->newUsageGuidePath());
    }

    public function testItAttachesReplacesAndRemovesAGuide(): void
    {
        self::assertNull($this->equipment->usageGuidePath);
        self::assertNull($this->equipment->removeUsageGuide(), 'There is nothing to remove.');

        self::assertNull($this->equipment->attachUsageGuide('a.pdf'));
        self::assertSame('a.pdf', $this->equipment->usageGuidePath);

        self::assertSame('a.pdf', $this->equipment->attachUsageGuide('b.pdf'));
        self::assertSame('b.pdf', $this->equipment->usageGuidePath);

        self::assertSame('b.pdf', $this->equipment->removeUsageGuide());
        self::assertNull($this->equipment->usageGuidePath);
    }

    public function testATextBelongsToTheCurrentGuide(): void
    {
        $this->equipment->attachUsageGuide('a.pdf');
        $text = new UsageGuideText($this->equipment);
        $this->equipment->attachUsageGuide('b.pdf');

        self::assertNull($text->content);
        $text->record('Hissez la voile.');

        self::assertSame('Hissez la voile.', $text->content);
        self::assertSame('a.pdf', $text->guidePath);
    }

    public function testAnEquipmentWithoutAGuideHasNoText(): void
    {
        $this->expectException(\LogicException::class);

        new UsageGuideText($this->equipment);
    }
}
