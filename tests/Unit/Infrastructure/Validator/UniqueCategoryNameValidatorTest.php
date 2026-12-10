<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Validator;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\Form\CategoryData;
use App\Infrastructure\Validator\UniqueCategoryName;
use App\Infrastructure\Validator\UniqueCategoryNameValidator;
use App\Tests\Double\InMemoryCategoryRepository;
use App\Tests\Double\StubSlugGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<UniqueCategoryNameValidator>
 */
#[CoversClass(UniqueCategoryName::class)]
#[CoversClass(UniqueCategoryNameValidator::class)]
final class UniqueCategoryNameValidatorTest extends ConstraintValidatorTestCase
{
    private InMemoryCategoryRepository $categories;
    private Association $association;
    private Category $boats;

    protected function setUp(): void
    {
        $this->categories = new InMemoryCategoryRepository();
        $this->association = Association::register('Club de voile', new StubSlugGenerator());
        $this->boats = new Category($this->association, 'Bateaux', ProcessingMode::Individual);
        $this->categories->save($this->boats);

        parent::setUp();
    }

    protected function createValidator(): UniqueCategoryNameValidator
    {
        return new UniqueCategoryNameValidator($this->categories);
    }

    #[TestWith(['Bateaux'])]
    #[TestWith([' bateaux '])]
    public function testItReportsANameThatAnotherCategoryHas(string $name): void
    {
        $this->validator->validate($this->data($name), new UniqueCategoryName());

        $this->buildViolation('A category of the association already has this name.')
            ->atPath('property.path.name')
            ->setInvalidValue($name)
            ->setCode(UniqueCategoryName::NOT_UNIQUE_ERROR)
            ->assertRaised();
    }

    public function testItAcceptsANewName(): void
    {
        $this->validator->validate($this->data('Gilets'), new UniqueCategoryName());

        $this->assertNoViolation();
    }

    public function testItAcceptsTheNameOfACategoryOfAnotherAssociation(): void
    {
        $other = Association::register('Club de tennis', new StubSlugGenerator());

        $this->validator->validate($this->data('Bateaux', new CategoryData($other->id)), new UniqueCategoryName());

        $this->assertNoViolation();
    }

    public function testItAcceptsTheCurrentNameOfTheEditedCategory(): void
    {
        $this->validator->validate(CategoryData::fromCategory($this->boats), new UniqueCategoryName());

        $this->assertNoViolation();
    }

    #[TestWith([null])]
    #[TestWith(['  '])]
    public function testItIgnoresAnEmptyName(?string $name): void
    {
        $this->validator->validate($this->data($name), new UniqueCategoryName());

        $this->assertNoViolation();
    }

    public function testItRejectsAnotherValue(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate('Bateaux', new UniqueCategoryName());
    }

    private function data(?string $name, ?CategoryData $data = null): CategoryData
    {
        $data ??= new CategoryData($this->association->id);
        $data->name = $name;

        return $data;
    }
}
