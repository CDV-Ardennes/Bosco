<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\UpdateCategory;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Tests\Double\InMemoryCategoryRepository;
use App\Tests\Double\StubSlugGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(UpdateCategory::class)]
final class UpdateCategoryTest extends TestCase
{
    use ClockSensitiveTrait;

    private InMemoryCategoryRepository $categories;
    private UpdateCategory $updateCategory;
    private Association $association;

    protected function setUp(): void
    {
        $this->categories = new InMemoryCategoryRepository();
        $this->updateCategory = new UpdateCategory($this->categories);
        $this->association = Association::register('Club de voile', new StubSlugGenerator());
    }

    public function testItUpdatesTheCategory(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $category = new Category($this->association, 'Bateaux', ProcessingMode::Individual, 'Dériveurs');
        $this->categories->save($category);
        $clock->sleep(3600);

        $updated = ($this->updateCategory)($this->association->id, $category->id, 'Gilets', ProcessingMode::Pooled, null);

        self::assertSame($category, $updated);
        self::assertSame('Gilets', $category->name);
        self::assertSame(ProcessingMode::Pooled, $category->processingMode);
        self::assertNull($category->description);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $category->updatedAt);
        self::assertSame(2, $this->categories->saves);
    }

    public function testItCannotUpdateACategoryOfAnotherAssociation(): void
    {
        $category = new Category($this->association, 'Bateaux', ProcessingMode::Individual);
        $this->categories->save($category);
        $other = Association::register('Club de tennis', new StubSlugGenerator());

        try {
            ($this->updateCategory)($other->id, $category->id, 'Balles', ProcessingMode::Quantity, null);
            self::fail('CategoryException was not thrown');
        } catch (CategoryException) {
            self::assertSame('Bateaux', $category->name);
        }
    }
}
