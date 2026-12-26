<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Slug\ReservedSlugs;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class AvailableSlugValidator extends ConstraintValidator
{
    public function __construct(private readonly AssociationRepository $associationRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AvailableSlug) {
            throw new UnexpectedTypeException($constraint, AvailableSlug::class);
        }

        // ValidValueObject reports an invalid slug, and an empty one is generated from the name.
        try {
            $slug = new Slug(\is_string($value) ? $value : '');
        } catch (ValueObjectException) {
            return;
        }

        if (ReservedSlugs::contains($slug)) {
            $this->context->buildViolation($constraint->reservedMessage)->setCode(AvailableSlug::RESERVED_ERROR)->addViolation();
        } elseif ($this->associationRepository->slugExists($slug)) {
            $this->context->buildViolation($constraint->notUniqueMessage)->setCode(AvailableSlug::NOT_UNIQUE_ERROR)->addViolation();
        }
    }
}
