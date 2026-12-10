<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Validator;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Siret;
use App\Infrastructure\Validator\ValidValueObject;
use App\Infrastructure\Validator\ValidValueObjectValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Validator\Exception\ConstraintDefinitionException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<ValidValueObjectValidator>
 */
#[CoversClass(ValidValueObject::class)]
#[CoversClass(ValidValueObjectValidator::class)]
final class ValidValueObjectValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): ValidValueObjectValidator
    {
        return new ValidValueObjectValidator();
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function testIgnoresEmptyValues(?string $value): void
    {
        $this->validator->validate($value, new ValidValueObject(Email::class));

        $this->assertNoViolation();
    }

    public function testAcceptsAValueTheConstructorAccepts(): void
    {
        $this->validator->validate('john@example.org', new ValidValueObject(Email::class));

        $this->assertNoViolation();
    }

    public function testReportsTheReasonOfTheValueObjectException(): void
    {
        $this->validator->validate('not an email', new ValidValueObject(Email::class));

        $this->buildViolation('Invalid email address')
            ->setParameter('{{ value }}', '"not an email"')
            ->setInvalidValue('not an email')
            ->setCode(ValidValueObject::INVALID_ERROR)
            ->assertRaised();
    }

    public function testReportsTheMessageOfTheConstraintWhenItIsSet(): void
    {
        $this->validator->validate('123', new ValidValueObject(Siret::class, message: 'Ce SIRET est invalide.'));

        $this->buildViolation('Ce SIRET est invalide.')
            ->setParameter('{{ value }}', '"123"')
            ->setInvalidValue('123')
            ->setCode(ValidValueObject::INVALID_ERROR)
            ->assertRaised();
    }

    public function testCallsTheFactoryWhenItIsSet(): void
    {
        $this->validator->validate('bad', new ValidValueObject(FactoryOnlyValueObject::class, factory: 'fromString'));

        $this->buildViolation('Rejected by the factory')
            ->setParameter('{{ value }}', '"bad"')
            ->setInvalidValue('bad')
            ->setCode(ValidValueObject::INVALID_ERROR)
            ->assertRaised();
    }

    public function testRejectsAClassThatDoesNotExist(): void
    {
        $this->expectException(ConstraintDefinitionException::class);

        new ValidValueObject('App\Domain\ValueObject\Missing'); // @phpstan-ignore argument.type (the class is missing on purpose)
    }

    public function testRejectsAFactoryThatIsNotAPublicStaticMethod(): void
    {
        $this->expectException(ConstraintDefinitionException::class);

        new ValidValueObject(Email::class, factory: 'missing');
    }
}

final readonly class FactoryOnlyValueObject
{
    private function __construct()
    {
    }

    public static function fromString(string $value): self
    {
        throw new ValueObjectException($value, 'Rejected by the factory');
    }
}
