# 0005. Forms and validation

- Status: Accepted
- Date: 2026-12-10

## Context

Users enter data through forms. Symfony Form and Symfony Validator handle the
submission, the CSRF token, the errors and their display. The aggregates of
ADR 0001 and ADR 0004 change state only through their methods, and value objects
reject invalid input with a `ValueObjectException`. A form bound to an aggregate
writes its properties directly, outside these methods, and an exception thrown
by a value object during the submission is not shown as a form error.

## Decision

- Forms use Symfony Form, and validation uses Symfony Validator.
- A form never writes to an aggregate. Its `data_class` is a data object
  (`XxxData`): a mutable class with public, nullable, scalar properties and
  their validation constraints. The form type and its data class go in
  `Infrastructure/Form/`.
- After `isSubmitted() && isValid()`, the controller builds the value objects
  from the data object and calls the use case of the Application layer. The use
  case calls the methods of the aggregate.
- The rules of a value object stay in the value object. To check them during
  validation, put the `#[ValidValueObject]` constraint
  (`Infrastructure/Validator/`) on the property:

  ```php
  #[Assert\NotBlank]
  #[ValidValueObject(Siret::class)]
  public ?string $siret = null;

  #[ValidValueObject(Email::class, factory: 'fromString')]
  public ?string $email = null;
  ```

  The validator builds the value object with its constructor, or with the
  public static method given in `factory`. When the value object throws a
  `ValueObjectException`, the validator reports a violation with the reason of
  the exception, or with the `message` of the constraint when it is set. Empty
  values are ignored: `NotBlank` reports them.
- Don't copy a value object rule as another constraint (`Regex`, `Length`...)
  on the data object.

## Consequences

- Each form needs a data class and a mapping to the use case in the
  controller. This is more code than binding the form to the entity.
- A value object is built twice for a valid submission: once by the validator
  and once by the controller. Value objects are cheap, so this cost is
  accepted.
- The reason of a `ValueObjectException` is shown to the user. It goes through
  the translator, in the `validators` domain, like the other violation
  messages.
