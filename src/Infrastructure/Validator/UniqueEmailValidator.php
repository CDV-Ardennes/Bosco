<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Exception\ValueObjectException;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\UserId;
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

        if (!\is_object($value)) {
            throw new UnexpectedValueException($value, 'object');
        }

        // NotBlank and ValidValueObject report an empty or invalid email.
        $email = $value->{$constraint->field};
        try {
            $user = $this->userRepository->findByEmail(new Email(\is_string($email) ? $email : ''));
        } catch (ValueObjectException) {
            return;
        }

        $userId = null === $constraint->userIdField ? null : $value->{$constraint->userIdField};
        if (null === $user || ($userId instanceof UserId && $user->id->equals($userId))) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->atPath($constraint->field)
            ->setInvalidValue($email)
            ->setCode(UniqueEmail::NOT_UNIQUE_ERROR)
            ->addViolation();
    }
}
