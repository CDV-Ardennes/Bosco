<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\CreateCategory;
use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Id\AssociationId;
use App\Tests\Double\InMemoryAssociationRepository;
use App\Tests\Double\InMemoryCategoryRepository;
use App\Tests\Double\StubSlugGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CreateCategory::class)]
final class CreateCategoryTest extends TestCase
{
    private InMemoryAssociationRepository $associations;
    private InMemoryCategoryRepository $categories;
    private CreateCategory $createCategory;

    protected function setUp(): void
    {
        $this->associations = new InMemoryAssociationRepository();
        $this->categories = new InMemoryCategoryRepository();
        $this->createCategory = new CreateCategory($this->associations, $this->categories);
    }

    public function testItCreatesACategoryInTheAssociation(): void
    {
        $association = Association::register('Club de voile', new StubSlugGenerator());
        $this->associations->save($association);

        $category = ($this->createCategory)($association->id, 'Bateaux', ProcessingMode::Individual, 'Dériveurs');

        self::assertSame($association, $category->association);
        self::assertSame('Bateaux', $category->name);
        self::assertSame(ProcessingMode::Individual, $category->processingMode);
        self::assertSame('Dériveurs', $category->description);
        self::assertSame($category, $this->categories->get($association->id, $category->id));
        self::assertSame(1, $this->categories->saves);
    }

    public function testItRejectsAnUnknownAssociation(): void
    {
        $this->expectException(AssociationException::class);

        ($this->createCategory)(AssociationId::create(), 'Bateaux', ProcessingMode::Individual);
    }
}
