# 0009. Uniqueness checks and reads

- Status: Accepted
- Date: 2026-12-10

## Context

The name of an equipment category must be unique in its association, without
regard to case: "Bateaux" and "bateaux" are the same name. A user who enters a
name that is already used must see an error on the form field, like any other
validation error.

ADR 0005 checks value objects with `#[ValidValueObject]`, but a uniqueness rule
depends on the other records, so a value object can't check it. Doctrine can't
map a unique index on an expression such as `LOWER(name)`, and
`doctrine:schema:validate` reports an index that the mapping doesn't declare.

ADR 0001 says that the use cases load the aggregates through the repositories.
It doesn't say how a controller loads the data that a page only displays.

## Decision

### Uniqueness

- The form validation checks a uniqueness rule. A class-level constraint on the
  data object (`#[UniqueCategoryName]` on `CategoryData`) calls a query method
  of the repository (`CategoryRepository::nameExists()`), and reports the
  violation on the field.
- The data object carries what the constraint needs and the form doesn't edit:
  the id of the association, and the id of the edited record, which the check
  leaves out. The controller sets them in the constructor of the data object.
- The query method takes the `AssociationId` (ADR 0003), and its docblock says
  how it compares the values (here: trimmed, without regard to case).
- The domain and the database don't enforce the rule: no check in the
  aggregate or in the use case, and no unique index.

### Data objects

- A property of a data object can be a backed enum of the domain
  (`?ProcessingMode`), with an `EnumType` field. This extends ADR 0005, which
  only mentions scalar properties.

### Reads

- A controller that only displays data calls the repository directly
  (`CategoryRepository::get()`, `listByAssociation()`), with the `AssociationId`
  of the current association. Only the changes of state go through a use case
  of the Application layer.
- A controller converts the `XxxException::notFound()` of a repository to a 404.

## Consequences

- Two requests at the same time can save the same name, because the database
  doesn't refuse the second one. The team accepts this risk for categories.
  A rule where a duplicate is harmful needs a unique index or a lock, and a new
  ADR.
- A use case called from somewhere else than a form (a console command, a
  message handler) doesn't check the uniqueness. That caller must check it.
- The uniqueness rule is tested with the validator and the repository, not
  with the aggregate.
