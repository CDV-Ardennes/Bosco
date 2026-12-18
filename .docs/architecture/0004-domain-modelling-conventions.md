# 0004. Domain modelling conventions

- Status: Accepted
- Date: 2026-12-10
- Amended: 2026-12-18 (no password, ADR 0034, issue #91)

## Context

ADR 0001 defines the layers and says that the domain has no dependency on
Symfony services, HTTP or the database client. The first aggregates,
`Association` and `User`, need the current time, a reference from one aggregate
to another, a slug that must be unique, and integration with Symfony Security.
ADR 0001 doesn't say how to do these things.

## Decision

### Timestamps and the current time

- Every entity has `createdAt` and `updatedAt` (`datetime_immutable` columns),
  from the `Timestamps` trait. The constructor sets both. Each method that
  changes the state calls `touch()`, which sets `updatedAt`.
- The domain reads the current time with `Symfony\Component\Clock\Clock::get()->now()`.
  The `symfony/clock` library has no service dependency, and tests control the
  time with `ClockSensitiveTrait::mockTime()`.
- The columns store whole seconds (`TIMESTAMP(0)`).

### References between aggregates

- An entity references the root of another aggregate with a Doctrine
  `ManyToOne`, so the database has a foreign key. Example: `User::$association`.
- The reference is public (`public private(set)`). Callers read through it:
  `$user->association?->id`. The entity has no proxy property or method that
  only returns a value of the referenced object, such as an `associationId`.
  Doctrine sets the id of a lazy reference without initializing it, so reading
  `->association->id` doesn't load the referenced entity.
- An aggregate never changes another aggregate through this reference.

### Named constructors

- When an entity has more than one way to be created, or needs a domain service
  to be created, it has a private constructor and static named constructors:
  `Association::register()`, `User::forAssociation()`, `User::superAdmin()`.

### Ports for rules that need infrastructure

- When a domain rule needs data or a library outside the domain, the domain
  defines an interface in `Domain/Service/`, and the infrastructure implements
  it. Example: `SlugGenerator`, implemented by `AsciiSlugGenerator` with the
  Symfony slugger and `AssociationRepository::slugExists()`.
- The named constructor receives the port as an argument.

### Symfony Security

- `App\Domain\Model\User` implements `UserInterface`. Since issue #91, it no
  longer implements `PasswordAuthenticatedUserInterface`: Coupée authenticates
  the users (ADR 0034). This interface is metadata for the security layer, like
  the Doctrine mapping attributes. This is a second pragmatic exception to the
  layer rule of ADR 0001.
- The user provider (`Infrastructure/Security/UserProvider`) loads users through
  `UserRepository`. The `entity` provider of Symfony can't be used, because it
  queries the `email` column with a string, and the column expects an `Email`.
- The domain stored the hashed password only, until issue #91 dropped it.

### Fixtures

- Foundry factories and stories go in `Infrastructure/DataFixtures/`, with the
  Doctrine fixtures. Tests and `make reset` use the same factories.
- A factory creates entities through their named constructors
  (`instantiateWith()`), never by writing properties.
- `AppFixtures` loads `AppStory`, so that `doctrine:fixtures:load` loads the
  stories.

## Consequences

- The domain depends on three libraries in addition to Doctrine mapping:
  `symfony/uid`, `symfony/clock` and `symfony/security-core`. None of them is a
  service.
- A test that compares timestamps after a round trip to the database must use
  `mockTime()` with whole seconds.
- Foundry is a dev dependency, but the factories are in `src/`. In production,
  where Foundry is not installed, the container skips the classes whose parent
  class is missing, and nothing uses them.
