# 0013. Aggregate lifecycle events and audit log

- Status: Accepted
- Date: 2026-12-13
- Amended: 2026-12-18 (last login of a user, no password, issue #91)
- Amended: 2026-12-27 (impersonation, ADR 0036)

## Context

Issue #6 asks for an audit log: every mutation (creation, change, deletion,
change of state, change of units) writes an entry with the association, the
user, the action, the target, what changed and the time. A read writes nothing.
The entries are append-only, and the entries of an association are read with
its `AssociationId` (ADR 0003).

The use cases don't know the logged-in user, and the repositories flush on each
save. Doctrine forbids a call to `flush()` in a `postFlush` listener.

Domain events, one for each mutation method, would need a class per method and
a change in each aggregate. The audit log only needs to know which entity was
created, changed or deleted, and what changed.

## Decision

### Lifecycle events

- Each entity that the audit log follows has three events in `Domain/Event/`:
  `XxxCreated`, `XxxChanged` and `XxxDeleted`, for `Association`, `User`,
  `Category`, `Equipment` and `EquipmentUnit`. They extend `LifecycleEvent`.
- These are not domain events: the entities don't record them. They describe
  what Doctrine saves.
- An event carries the association (null for a super admin), the id of the
  target, the changes, the logged-in user (null for a console command, a fixture
  or a worker), the super admin who impersonates this user (ADR 0036) and the
  time. Its action is `<target_type>.<created|changed|deleted>`,
  such as `equipment_unit.changed`.
- The changes use the column names:
  - creation: the value of each column;
  - change: `[old, new]` for each changed column;
  - deletion: a `label` (a name, an email or a unit label).
- The changes leave out `id`, `created_at`, `updated_at` and `last_login_at`.
  An update of these columns only dispatches no event, so a login writes no
  entry. A change of the names that Coupée gives at the login is recorded
  (ADR 0034). The users have no password since issue #91.
- A unit of a pooled equipment has its own events. A change of state is an
  `EquipmentChanged` or `EquipmentUnitChanged` with the `state` column.

### Dispatch

- `Infrastructure/Doctrine/LifecycleEventListener` listens to `onFlush`. It
  reads the scheduled insertions, updates and deletions of the UnitOfWork and
  their change sets, and dispatches the events with the Symfony
  `EventDispatcher`. It converts the values (value objects, enums, dates,
  references) to scalars.
- A deletion done by the database (`ON DELETE CASCADE`) dispatches no event:
  deleting a category dispatches `CategoryDeleted` and nothing for its
  equipment.
- Every flush is followed, the Foundry fixtures included.

### Audit log

- `Application/Audit/RecordAuditLog` is an `#[AsEventListener]` whose argument
  is the union of the lifecycle events. It leaves out `AssociationDeleted`,
  because deleting an association deletes its audit log. ADR 0001 mentions only
  message handlers in the Application layer: an event listener is the
  synchronous equivalent.
- `DoctrineAuditLogRepository::add()` persists the entry and computes its change
  set, as Doctrine asks for an entity persisted during `onFlush`. The entry is
  written in the same transaction as the change: both are saved, or neither.
- `AuditLog` is a `final readonly` class, mapped as a `readOnly` entity, and the
  repository has no method to remove an entry. ADR 0001 asks for `private(set)`
  properties, because the other entities change: an entry never changes, so its
  properties are `readonly`. Doctrine can still make a lazy object of a `final`
  class, because the native lazy objects of PHP 8.4 are enabled. It has no `updatedAt`, unlike
  the rule of ADR 0004, because an entry never changes.
- `audit_log.association_id` has a foreign key with `ON DELETE CASCADE`, like
  every tenant table (ADR 0003). `actor_id` has a foreign key with
  `ON DELETE SET NULL`, and so has `impersonator_id` (ADR 0036). `target_id` has
  no foreign key, because the target can be deleted.
- The start and the end of an impersonation are entries too, but not lifecycle
  events: `AuditLogRepository::save()` writes them (ADR 0036).
- There is no page for the audit log yet, so `AuditLogRepository` only adds
  entries. The page adds the method that reads them.

## Consequences

- The aggregates and the use cases don't change. A new mutation of a followed
  entity is in the audit log without new code.
- An entry says what changed, not why: a transition and an edit of the state
  look the same. A use case that needs to keep its intent would need a real
  domain event and a new ADR.
- A new followed entity needs its three events, a line in
  `LifecycleEventListener` and a type in the union of `RecordAuditLog`. A new
  column type that the listener can't convert throws an exception.
- Another listener can subscribe to the events of one entity, for example to
  send a notification. It runs inside the flush, so it must not call `flush()`.
  Asynchronous work needs a message sent to Messenger, and a new ADR.
- Following ADR 0001, the unit tests use PHPUnit doubles, and the project has no
  in-memory audit log. The integration tests check the listener against the
  database.
