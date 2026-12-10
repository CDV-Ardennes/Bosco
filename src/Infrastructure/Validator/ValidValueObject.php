<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\ConstraintDefinitionException;

/**
 * Checks that a value object accepts the value: the validator builds the value object
 * and reports the reason of the ValueObjectException as a violation.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class ValidValueObject extends Constraint
{
    public const string INVALID_ERROR = '7d0a6c2e-4f7b-4c43-9a7e-2b6c1d3e5f80';

    protected const array ERROR_NAMES = [
        self::INVALID_ERROR => 'INVALID_ERROR',
    ];

    /**
     * @param class-string  $class   the value object class
     * @param string|null   $factory a public static method of the class that builds it, instead of the constructor
     * @param string|null   $message replaces the reason of the exception
     * @param string[]|null $groups
     */
    public function __construct(
        public string $class,
        public ?string $factory = null,
        public ?string $message = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);

        if (!class_exists($this->class)) {
            throw new ConstraintDefinitionException(\sprintf('The "%s" constraint requires an existing class, "%s" given.', self::class, $this->class));
        }

        if (null !== $this->factory) {
            $method = new \ReflectionClass($this->class)->hasMethod($this->factory)
                ? new \ReflectionMethod($this->class, $this->factory)
                : null;

            if (null === $method || !$method->isPublic() || !$method->isStatic()) {
                throw new ConstraintDefinitionException(\sprintf('The factory "%s::%s()" of the "%s" constraint must be a public static method.', $this->class, $this->factory, self::class));
            }
        }
    }
}
