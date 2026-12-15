# 0026. Maintenance

- Status: Accepted
- Date: 2026-12-15

## Context

Issue #45 asks Bosco to follow the maintenance of the equipment: an oil change
on an outboard engine, new spark plugs, grease on the steering. The CVVFCM
follows this work in a spreadsheet, with one tab of planned operations and one
tab of history per boat. The admins of the association plan operations, record
the work when it is done, and read what is coming and what was done.

An operation is one step of a maintenance. A maintenance is the work done on
one day, by one performer, and has at least one operation. A planned operation
belongs to no maintenance until it is done. ADR 0004 says that an aggregate
never changes another aggregate.

## Decision

### One table for the operations

- `MaintenanceOperation` is one table, `maintenance_operation`, for the planned
  and the done operations. A planned operation has no `maintenance_id`. A done
  operation has the id of its maintenance.
- When a maintenance records a planned operation, the operation joins the
  maintenance: `maintenance_id` is set, and its date is replaced by the date of
  the maintenance. The operation keeps its id, so the audit log follows it from
  the plan to the work.
- The operation keeps its own `date` column, so that the lists of planned and
  done operations read one table. `Maintenance::revise()` moves the date of
  every operation when the date of the maintenance changes.
- The note of a planned operation and the remark of a done operation are the
  same column, `remark`. The note is the default remark when the operation is
  done. The cost, in euro cents, is set for a done operation only.
- Another design was considered: two tables, one for the planned operations and
  one for the operations of a maintenance, and a recording that deletes the
  planned operation and creates a done one. It was not kept: the operation
  would change its id, and the planned and the done operations would need two
  lists.

### Two aggregates

- A planned operation is an aggregate of its own, saved by
  `MaintenanceOperationRepository`. `MaintenanceOperation::plan()` creates it,
  and `reschedule()` changes it while it is planned.
- `Maintenance` is the root of the work done. `Maintenance::record()` creates
  it with the planned operations that were done and the extra operations. It
  checks every planned operation before it changes one: each one must be
  planned and have the same target as the maintenance. From then on, only
  `Maintenance` changes its operations (`join()`, `revise()` and `moveTo()` are
  `@internal`). This is the exception to ADR 0004: an operation moves from its
  own aggregate into the `Maintenance` aggregate once, when the work is
  recorded.
- `Maintenance::$operations` is a `OneToMany` with `cascade: persist` and
  `orphanRemoval`, like `Equipment::$units`. One flush saves the maintenance,
  the planned operations that joined it and the extra ones. Deleting a
  maintenance deletes its operations through Doctrine, so the audit log records
  each one (ADR 0013). `maintenance_id` also has `ON DELETE CASCADE`.
- A maintenance has at least one operation: `record()` and `revise()` refuse a
  maintenance with none. Its date is today or before, and is checked with the
  clock (ADR 0004).

### The target

- An operation and a maintenance target one item: an equipment of the
  Individual or the Quantity mode, or a pooled equipment as a whole, or one of
  its units. Both tables have `equipment_id`, and a nullable
  `equipment_unit_id` for a unit of a pooled equipment, like `defect_report`
  (ADR 0017).
- The forms don't check the state: an admin plans and records maintenance on a
  decommissioned item. The maintenance page and the dashboard leave out the
  operations of decommissioned equipment and units, in the queries of the
  repository. The equipment page and the history keep them.
- A maintenance doesn't change the state of the item. The admin uses the
  transitions of ADR 0012.

### The performer

- The performer is a member of the association (`performer_id`, a foreign key
  to `app_user` with `ON DELETE SET NULL`), or a name typed as free text
  (`performer_name`), never both. The `Performer` value object carries the
  choice.
- When the member is deleted, the maintenance has no performer, and the pages
  say "deleted member".

### Costs

- The total cost of a maintenance is the sum of the costs of its operations,
  computed by `Maintenance::totalCost()`. An operation with no cost counts 0.
  The total is never stored.
- `Domain/Maintenance/MaintenanceCosts::perYear()` computes the cost per year
  of the maintenance date, for the equipment page.

### Access and pages

- Only the admins of the association (`AssociationVoter::ADMIN`) see, plan,
  record, edit and delete maintenance: in the web pages, in the MCP tools
  (ADR 0021) and in the chatbot, which asks for a confirmation before each
  write (ADR 0024).
- The forms that are opened from an item are under its route:
  `/{slug}/materiel/{id}[/units/{unitId}]/maintenance/...`. The maintenance
  page, the history and the edit forms are under `/{slug}/maintenance`.
- The form of a maintenance adds and removes operation rows with the
  `form_collection` Stimulus controller, from the prototype of the
  `CollectionType` (ADR 0016). The controller is generic: other collections
  can use it. Without JavaScript, the record form has one empty extra row.
- The name field suggests the names of the operations already used in the
  association, with a native `<datalist>`.
- An overdue operation, planned on a day before today, shows the word "En
  retard" in the new warning colour (`--color-warning`).

## Consequences

- The lists read one table, and an operation keeps its id from the plan to the
  work.
- The date of a done operation repeats the date of its maintenance. Only
  `Maintenance` changes it, so the two dates stay equal.
- The "at least one operation" rule is checked by `Maintenance` only. A planned
  operation can't be deleted once it has joined a maintenance: it is removed
  from the edit form of the maintenance, which keeps at least one.
- Recurring operations, the engine card (#52), a cost report page, and editing
  or deleting through MCP are out of scope.
