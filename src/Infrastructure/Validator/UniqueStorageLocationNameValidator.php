<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\Form\StorageLocationData;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniqueStorageLocationNameValidator extends ConstraintValidator
{
    public function __construct(private readonly StorageLocationRepository $storageLocationRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueStorageLocationName) {
            throw new UnexpectedTypeException($constraint, UniqueStorageLocationName::class);
        }

        if (!$value instanceof StorageLocationData) {
            throw new UnexpectedValueException($value, StorageLocationData::class);
        }

        // NotBlank reports empty names.
        if (null === $value->name || '' === trim($value->name)) {
            return;
        }

        if ($this->storageLocationRepository->nameExists($value->associationId, $value->name, $value->storageLocationId)) {
            $this->context->buildViolation($constraint->message)
                ->atPath('name')
                ->setInvalidValue($value->name)
                ->setCode(UniqueStorageLocationName::NOT_UNIQUE_ERROR)
                ->addViolation();
        }
    }
}
