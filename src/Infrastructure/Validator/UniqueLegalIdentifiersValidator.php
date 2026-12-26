<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Infrastructure\Form\AssociationEditData;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniqueLegalIdentifiersValidator extends ConstraintValidator
{
    public function __construct(private readonly AssociationRepository $associationRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueLegalIdentifiers) {
            throw new UnexpectedTypeException($constraint, UniqueLegalIdentifiers::class);
        }

        if (!$value instanceof AssociationEditData) {
            throw new UnexpectedValueException($value, AssociationEditData::class);
        }

        if (self::isUsed($value->rna, fn (string $rna): bool => $this->associationRepository->rnaExists(new Rna($rna), $value->associationId))) {
            $this->addViolation('rna', $value->rna, $constraint->rnaMessage);
        }
        if (self::isUsed($value->siret, fn (string $siret): bool => $this->associationRepository->siretExists(new Siret($siret), $value->associationId))) {
            $this->addViolation('siret', $value->siret, $constraint->siretMessage);
        }
    }

    /**
     * @param callable(string): bool $exists
     */
    private static function isUsed(?string $number, callable $exists): bool
    {
        // ValidValueObject reports an invalid number, and both numbers are optional.
        try {
            return null !== $number && $exists($number);
        } catch (ValueObjectException) {
            return false;
        }
    }

    private function addViolation(string $field, ?string $number, string $message): void
    {
        $this->context->buildViolation($message)
            ->atPath($field)
            ->setInvalidValue($number)
            ->setCode(UniqueLegalIdentifiers::NOT_UNIQUE_ERROR)
            ->addViolation();
    }
}
