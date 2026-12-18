<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Form\MemberData;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniqueEmailValidator extends ConstraintValidator
{
    public function __construct(private readonly UserRepository $userRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueEmail) {
            throw new UnexpectedTypeException($constraint, UniqueEmail::class);
        }

        if (!$value instanceof MemberData) {
            throw new UnexpectedValueException($value, MemberData::class);
        }

        // NotBlank and ValidValueObject report an empty or invalid email.
        try {
            $email = new Email($value->email ?? '');
        } catch (ValueObjectException) {
            return;
        }

        if (null !== $this->userRepository->findByEmail($email)) {
            $this->context->buildViolation($constraint->message)
                ->atPath('email')
                ->setInvalidValue($value->email)
                ->setCode(UniqueEmail::NOT_UNIQUE_ERROR)
                ->addViolation();
        }
    }
}
