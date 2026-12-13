<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Validator;

use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Form\CategoryData;
use App\Infrastructure\Validator\UniqueCategoryName;
use App\Infrastructure\Validator\UniqueCategoryNameValidator;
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
    private CategoryRepository $categoryRepository;

    protected function setUp(): void
    {
        $this->categoryRepository = self::createStub(CategoryRepository::class);

        parent::setUp();
    }

    protected function createValidator(): UniqueCategoryNameValidator
    {
        return new UniqueCategoryNameValidator($this->categoryRepository);
    }

    public function testItReportsANameThatAnotherCategoryHas(): void
    {
        $this->categoryRepository = self::createStub(CategoryRepository::class);
        $this->categoryRepository->method('nameExists')->willReturn(true);
        $this->validator = $this->createValidator();

        $this->validate($this->data('Bateaux'), new UniqueCategoryName());

        $this->buildViolation('A category of the association already has this name.')
            ->atPath('property.path.name')
            ->setInvalidValue('Bateaux')
            ->setCode(UniqueCategoryName::NOT_UNIQUE_ERROR)
            ->assertRaised();
    }

    public function testItAcceptsANameThatNoOtherCategoryHas(): void
    {
        $this->categoryRepository = self::createStub(CategoryRepository::class);
        $this->categoryRepository->method('nameExists')->willReturn(false);
        $this->validator = $this->createValidator();

        $this->validate($this->data('Gilets'), new UniqueCategoryName());

        $this->assertNoViolation();
    }

    public function testItLeavesOutTheEditedCategory(): void
    {
        $associationId = AssociationId::create();
        $categoryId = CategoryId::create();
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->once())
            ->method('nameExists')
            ->with($associationId, 'Bateaux', $categoryId)
            ->willReturn(false);
        $this->categoryRepository = $categoryRepository;
        $this->validator = $this->createValidator();

        $this->validate($this->data('Bateaux', new CategoryData($associationId, $categoryId)), new UniqueCategoryName());

        $this->assertNoViolation();
    }

    #[TestWith([null])]
    #[TestWith(['  '])]
    public function testItIgnoresAnEmptyName(?string $name): void
    {
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->never())->method('nameExists');
        $this->categoryRepository = $categoryRepository;
        $this->validator = $this->createValidator();

        $this->validate($this->data($name), new UniqueCategoryName());

        $this->assertNoViolation();
    }

    public function testItRejectsAnotherValue(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validate('Bateaux', new UniqueCategoryName());
    }

    private function data(?string $name, ?CategoryData $data = null): CategoryData
    {
        $data ??= new CategoryData(AssociationId::create());
        $data->name = $name;

        return $data;
    }
}
