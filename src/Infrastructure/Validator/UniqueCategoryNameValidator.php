<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Repository\CategoryRepository;
use App\Infrastructure\Form\CategoryData;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniqueCategoryNameValidator extends ConstraintValidator
{
    public function __construct(private readonly CategoryRepository $categoryRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueCategoryName) {
            throw new UnexpectedTypeException($constraint, UniqueCategoryName::class);
        }

        if (!$value instanceof CategoryData) {
            throw new UnexpectedValueException($value, CategoryData::class);
        }

        // NotBlank reports empty names.
        if (null === $value->name || '' === trim($value->name)) {
            return;
        }

        if ($this->categoryRepository->nameExists($value->associationId, $value->name, $value->categoryId)) {
            $this->context->buildViolation($constraint->message)
                ->atPath('name')
                ->setInvalidValue($value->name)
                ->setCode(UniqueCategoryName::NOT_UNIQUE_ERROR)
                ->addViolation();
        }
    }
}
