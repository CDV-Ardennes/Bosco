<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Category::class)]
final class CategoryTest extends TestCase
{
    use ClockSensitiveTrait;

    private Association $association;

    protected function setUp(): void
    {
        $this->association = Association::register('Club de voile', self::slugGenerator());
    }

    public function testItIsCreatedInAnAssociation(): void
    {
        self::mockTime('2026-12-10 10:00:00');

        $category = new Category($this->association, '  Bateaux  ', ProcessingMode::Individual, '  Dériveurs  ');

        self::assertSame($this->association, $category->association);
        self::assertSame((string) $this->association->id, (string) $category->association->id);
        self::assertSame('Bateaux', $category->name);
        self::assertSame(ProcessingMode::Individual, $category->processingMode);
        self::assertSame('Dériveurs', $category->description);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $category->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $category->updatedAt);
    }

    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testAnEmptyDescriptionIsStoredAsNull(?string $description): void
    {
        $category = new Category($this->association, 'Bateaux', ProcessingMode::Individual, $description);

        self::assertNull($category->description);
    }

    public function testEachCategoryGetsADistinctIdentity(): void
    {
        $first = new Category($this->association, 'Bateaux', ProcessingMode::Individual);
        $second = new Category($this->association, 'Bateaux', ProcessingMode::Individual);

        self::assertNotEquals((string) $first->id, (string) $second->id);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testItRejectsAnEmptyName(string $name): void
    {
        $this->expectException(CategoryException::class);

        new Category($this->association, $name, ProcessingMode::Quantity);
    }

    public function testItAcceptsANameOfTheMaximumLength(): void
    {
        $name = str_repeat('é', Category::NAME_MAX_LENGTH);

        self::assertSame($name, new Category($this->association, $name, ProcessingMode::Quantity)->name);
    }

    public function testItRejectsATooLongName(): void
    {
        $this->expectException(CategoryException::class);

        new Category($this->association, str_repeat('é', Category::NAME_MAX_LENGTH + 1), ProcessingMode::Quantity);
    }

    public function testItIsRenamed(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $category = new Category($this->association, 'Bateaux', ProcessingMode::Individual);
        $clock->sleep(3600);

        $category->rename(' Voiliers ');

        self::assertSame('Voiliers', $category->name);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $category->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $category->updatedAt);
    }

    public function testRenamingRejectsAnEmptyName(): void
    {
        $category = new Category($this->association, 'Bateaux', ProcessingMode::Individual);

        $this->expectException(CategoryException::class);

        $category->rename(' ');
    }

    public function testItChangesItsProcessingMode(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $category = new Category($this->association, 'Gilets', ProcessingMode::Quantity);
        $clock->sleep(3600);

        $category->changeProcessingMode(ProcessingMode::Pooled);

        self::assertSame(ProcessingMode::Pooled, $category->processingMode);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $category->updatedAt);
    }

    public function testItChangesAndRemovesItsDescription(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $category = new Category($this->association, 'Gilets', ProcessingMode::Quantity);
        $clock->sleep(3600);

        $category->describe('Gilets de sauvetage');

        self::assertSame('Gilets de sauvetage', $category->description);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $category->updatedAt);

        $category->describe('');

        self::assertNull($category->description);
    }

    private static function slugGenerator(string $slug = 'stub'): SlugGenerator
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return $slugGenerator;
    }
}
