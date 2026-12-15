<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\AttributeDefinition;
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

    public function testItDefinesItsAttributesInOrder(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $category = new Category($this->association, 'Bateaux moteur', ProcessingMode::Individual);
        $clock->sleep(60);
        $brand = AttributeDefinition::create('  Marque ', AttributeType::Text);
        $power = AttributeDefinition::create('Puissance (CV)', AttributeType::Number);

        $change = $category->defineAttributes([$brand, $power]);

        self::assertTrue($change->isEmpty());
        self::assertSame([$brand, $power], $category->attributes);
        self::assertSame('Marque', $category->attributes[0]->name);
        self::assertSame($power, $category->attribute($power->id));
        self::assertSame($power, $category->attributeByName(' puissance (cv) '));
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:01:00'), $category->updatedAt);
    }

    public function testItRefusesTwoAttributesWithTheSameName(): void
    {
        $category = new Category($this->association, 'Bateaux moteur', ProcessingMode::Individual);

        $this->expectExceptionObject(CategoryException::duplicateAttributeName('marque'));

        $category->defineAttributes([AttributeDefinition::create('Marque', AttributeType::Text), AttributeDefinition::create('marque', AttributeType::Number)]);
    }

    public function testItSaysWhichAttributesARemovedOrRetyped(): void
    {
        $category = new Category($this->association, 'Bateaux moteur', ProcessingMode::Individual);
        $brand = AttributeDefinition::create('Marque', AttributeType::Text);
        $power = AttributeDefinition::create('Puissance', AttributeType::Text);
        $plugs = AttributeDefinition::create('Bougies', AttributeType::Text);
        $category->defineAttributes([$brand, $power, $plugs]);

        $change = $category->defineAttributes([
            new AttributeDefinition($power->id, 'Puissance (CV)', AttributeType::Number),
            new AttributeDefinition($brand->id, 'Marque du moteur', AttributeType::Text),
        ]);

        self::assertSame([(string) $plugs->id], $change->removed);
        self::assertSame([(string) $power->id => [AttributeType::Text, AttributeType::Number]], $change->retyped);
        self::assertSame(['Puissance (CV)', 'Marque du moteur'], array_map(static fn (AttributeDefinition $attribute): string => $attribute->name, $category->attributes));
    }

    public function testAnUnchangedListKeepsTheDefinitions(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $category = new Category($this->association, 'Bateaux moteur', ProcessingMode::Individual);
        $brand = AttributeDefinition::create('Marque', AttributeType::Text);
        $category->defineAttributes([$brand]);
        $clock->sleep(60);

        $category->defineAttributes([new AttributeDefinition($brand->id, 'Marque', AttributeType::Text)]);

        self::assertSame($brand, $category->attributes[0]);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $category->updatedAt);
    }

    public function testItSaysWhenNoAttributeHasAName(): void
    {
        $category = new Category($this->association, 'Bateaux moteur', ProcessingMode::Individual);
        $category->defineAttributes([AttributeDefinition::create('Marque', AttributeType::Text)]);

        $this->expectExceptionObject(CategoryException::attributeNotFound('Couleur', ['Marque']));

        $category->attributeByName(' Couleur ');
    }

    private static function slugGenerator(string $slug = 'stub'): SlugGenerator
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return $slugGenerator;
    }
}
