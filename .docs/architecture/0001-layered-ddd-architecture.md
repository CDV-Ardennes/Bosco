# 0001. Layered DDD architecture

- Status: Accepted
- Date: 2026-12-10

## Context

Bosco manages the lifecycle of the equipment of French associations (sport
items and other material): inventory, booking, availability. These rules change
often and must be tested without a database or HTTP. Layline, another project of
the same team, uses a layered DDD structure that works well, and the team wants
the same structure here.

## Decision

The code under `src/` has three layers. A layer only depends on the layers above
it in this list:

1. `App\Domain`: the business model and rules. No dependency on Symfony
   services, HTTP or the database client.
2. `App\Application`: the use cases. They load aggregates through repository
   interfaces, call domain methods, save, and dispatch messages.
3. `App\Infrastructure`: everything technical. Controllers, Doctrine
   repositories and DBAL types, fixtures, console commands, adapters for external
   services.

### Domain

- `Domain/Model/`: entities and aggregates. Doctrine mapping is written as
  attributes on these classes (a pragmatic exception to the layer rule: the
  mapping is metadata only). Properties use `private(set)`. State changes go
  through intention-revealing methods (`book()`, `return()`), never setters.
  Child entities of an aggregate are created only by the aggregate root.
- `Domain/ValueObject/`: immutable `final readonly` classes. Typed identifiers go
  in `Domain/ValueObject/Id/` (`ItemId`, `BookingId`...). Each one is an empty
  `final` subclass of the abstract `Id`, which wraps a UUID v7, has a `create()`
  factory and an `equals()` method, and throws `ValueObjectException` on invalid
  input.
- `Domain/Repository/`: one interface per aggregate, typically `get(XxxId)`,
  which throws `XxxException::notFound()`, and `save(Xxx)`.
- `Domain/Exception/`: `final class XxxException extends \DomainException
  implements App\Domain\Exception\Exception`, built with named constructors
  (`XxxException::notFound($id)`).
- `Domain/Service/`: domain services, and interfaces (ports) for what the domain
  needs from the outside.
- A business area with several pure classes that are not entities gets its own
  folder, for example `Domain/Availability/`.

### Application

- `Application/<Context>/`: one invokable `final` class per use case
  (`Application/Booking/BookItem.php`).
- Async work: the message goes in `Application/<Context>/Message/`, the handler
  is a `#[AsMessageHandler]` class in `Application/<Context>/`, and the routing
  goes in the Messenger configuration. Messages carry scalar ids, not objects.
  Handlers stay idempotent, because a message can be delivered twice.

### Infrastructure

- `Infrastructure/Controller/`: thin controllers and their input DTOs.
- `Infrastructure/Repository/`: `DoctrineXxxRepository`, registered for the
  domain interface with `#[AsAlias(XxxRepository::class)]`.
- `Infrastructure/Doctrine/Type/`: one DBAL type per typed identifier or value
  object, registered with `#[AsDbalType]`. The types of the ids extend
  `AbstractIdType`, and the types of the value objects that wrap one string
  extend `AbstractStringValueType`: a concrete type only gives its name and its
  class. Layline copies the conversion code in each type instead.
- `Infrastructure/DataFixtures/`: Doctrine fixtures.

### Tests

The tests form a pyramid. Each level replaces a different part of the
application:

- `tests/Unit/` mirrors `src/`. A unit test runs without the kernel and without
  the database. It uses the real entities and value objects. It replaces each
  interface that the tested class depends on (repository, port of
  `Domain/Service/`, Symfony interface) with a PHPUnit test double:
  `createStub()` to return values, `createMock()` only to check that a method is
  called (`expects()`).
- A unit test never replaces a concrete class of `src/`, and the project has no
  hand-written fakes or in-memory implementations of its interfaces.
- `tests/Integration/`: the Infrastructure classes (Doctrine repositories,
  mapping, fixtures) against the real database, with the services of the
  kernel. A test can stub a port that the tested class doesn't use, to build
  its data. Each test runs in a transaction that is rolled back.
- `tests/Functional/`: HTTP tests with `WebTestCase`, on the real stack: the
  kernel, the real services and the real database. Nothing is replaced. Each
  test runs in a transaction that is rolled back.

## Consequences

- Domain and Application rules are tested with plain PHPUnit and stubs of the
  interfaces, which is fast.
- A stub doesn't check what the real implementation does, for example that a
  repository filters on the association. The integration tests of the
  implementation check it.
- Each new aggregate needs an id class, a DBAL type, a repository interface and
  a Doctrine repository. This is more code than a standard Symfony entity, and
  the team accepts it.
- Domain entities depend on Doctrine mapping attributes. Moving to XML mapping
  later is possible without changes to the behaviour.
