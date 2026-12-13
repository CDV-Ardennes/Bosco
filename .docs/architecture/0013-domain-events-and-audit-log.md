# 0013. Domain events and audit log

- Status: Accepted
- Date: 2026-12-13

## Context

Issue #6 asks for an audit log: every mutation (creation, change, deletion,
change of state, change of units) writes an entry with the association, the
user, the action, the target, what changed and the time. A read writes nothing.
The entries are append-only, and the entries of an association are read with
its `AssociationId` (ADR 0003).

The use cases don't know the logged-in user, and the repositories flush on each
save. The project had no domain events. Doctrine forbids a call to `flush()` in
a `postFlush` listener.

## Decision

### Domain events

- An aggregate root records a domain event in each named constructor and each
  method that changes its state. The events are `final readonly` classes in
  `Domain/Event/`, one per mutation, such as `EquipmentTransitionApplied`.
- Each event implements `DomainEvent`, which says what the audit log keeps:
  the association (null for a change at the level of the platform, such as a
  super admin), a dotted snake_case action (`equipment.transition_applied`), a
  target type (`equipment_unit`), a target id and the changes.
- The changes are what the mutation received, not the previous values. A
  creation event keeps the values at the time of the creation. An event never
  holds a secret: `UserPasswordChanged` has no data.
- A method records its event only when a value changes. The edit forms call
  every method, and a save without change writes no entry.
- The changes of a child entity are recorded by the root: `Equipment` records
  `EquipmentUnitAdded`, with the unit as target.
- The roots implement `RecordsEvents` with the `EventRecorder` trait. The list
  of events is a property that Doctrine doesn't map.
- An event references the entities, as ADR 0004 asks for references between
  aggregates. This is possible because the events are dispatched during the
  flush, in the same process.

### Dispatch

- `Infrastructure/Doctrine/DomainEventListener` listens to `onFlush`. It
  releases the events of the entities of the identity map, and dispatches each
  one with the Symfony `EventDispatcher`, wrapped in a `RecordedEvent` with the
  logged-in user (from Symfony Security, null for a console command, a fixture
  or a worker) and the time. The domain events don't know the user.
- A deletion has no domain method. The listener creates an `AggregateDeleted`
  event for each scheduled deletion of a root, with a label of the target (a
  name or an email). An `Association` records nothing when it is deleted: its
  audit log is deleted with it.
- A deletion done by the database (`ON DELETE CASCADE`) writes no entry: the
  entry of the deleted parent covers it.
- Every flush is audited, the Foundry fixtures included.

### Audit log

- `Application/Audit/RecordAuditLog` is an `#[AsEventListener]` of
  `RecordedEvent`. It creates an `AuditLog` and adds it to the
  `AuditLogRepository`. ADR 0001 mentions only message handlers in the
  Application layer: an event listener is the synchronous equivalent.
- `DoctrineAuditLogRepository::add()` persists the entry and computes its change
  set, as Doctrine asks for an entity persisted during `onFlush`. The entry is
  written in the same transaction as the mutation: both are saved, or neither.
- `AuditLog` is a `readOnly` entity with no method that changes it, and the
  repository has no method to remove an entry. It has no `updatedAt`, unlike
  the rule of ADR 0004, because an entry never changes.
- `audit_log.association_id` has a foreign key with `ON DELETE CASCADE`, like
  every tenant table (ADR 0003): deleting an association deletes its audit log.
  `actor_id` has a foreign key with `ON DELETE SET NULL`. `target_id` has no
  foreign key, because the target can be deleted.
- `AuditLogRepository::listByAssociation()` reads the entries of one
  association. There is no page for the audit log yet.

## Consequences

- A new mutation needs an event class and a call to `record()` in the
  aggregate. A mutation without an event writes no entry: the unit tests of
  each aggregate check its events.
- A new aggregate root that can be deleted needs a label in
  `DomainEventListener::deletionOf()`, or the listener throws.
- Each flush loops over the identity map. This is small for a request, and
  would need care for a batch that keeps many entities in memory.
- Another listener can react to `RecordedEvent`, for example to send a
  notification. It runs inside the flush, so it must not call `flush()`.
  Asynchronous work needs a message sent to Messenger, and a new ADR.
- The integration tests check the listener and the repository against the
  database. Following ADR 0001, the unit tests use PHPUnit doubles, and the
  project has no in-memory audit log.
