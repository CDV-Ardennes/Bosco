<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Exception\ValueObjectException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class ValidValueObjectValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidValueObject) {
            throw new UnexpectedTypeException($constraint, ValidValueObject::class);
        }

        // NotBlank reports empty values.
        if (null === $value || '' === $value) {
            return;
        }

        try {
            null === $constraint->factory
                ? new ($constraint->class)($value)
                : ($constraint->class)::{$constraint->factory}($value);
        } catch (ValueObjectException $exception) {
            $this->context->buildViolation($constraint->message ?? $exception->reason)
                ->setParameter('{{ value }}', $this->formatValue($value))
                ->setInvalidValue($value)
                ->setCode(ValidValueObject::INVALID_ERROR)
                ->addViolation();
        }
    }
}
