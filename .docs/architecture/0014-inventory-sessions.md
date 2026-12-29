# 0014. Inventory sessions

- Status: Accepted
- Date: 2026-12-13
- Amended: 2026-12-29 (the result "missing" of a unit sheet, issue #99)

## Context

Issue #10 asks for inventory sessions: volunteers count the equipment on the
field, record the state of each item, and may add a comment and a photo. A
session concerns one piece of equipment, and follows its processing mode
(ADR 0012): the counted quantity for `Quantity`, the state of each unit for
`Pooled`, the state of the equipment for `Individual`. The past sessions are
kept as history.

A validated sheet changes the equipment: its quantity, its state or the state of
a unit. ADR 0004 says that an aggregate never changes another aggregate, and the
repositories flush on each save. The photos need a storage outside the database,
and must not be readable by another association (ADR 0003).

ADR 0009 refuses unique indexes for the uniqueness rules, except where a
duplicate is harmful, with a new ADR.

## Decision

### The Inventory aggregate

- `Inventory` is the aggregate root, in the table `inventory`. It references its
  association and its equipment (`ON DELETE CASCADE`). Its status is
  `in_progress` or `closed`. It records who started and closed it, and when
  (`ON DELETE SET NULL` for the users).
- `InventorySheet` is a child entity, in the table `inventory_sheet`. Only
  `Inventory` creates and changes its sheets. A sheet records the counted
  quantity (`Quantity`) or the state found (`Pooled`, `Individual`), a comment,
  the path of a photo, the user who saved it last, and its status: `draft` or
  `validated`.
- Each item has at most one sheet in a session: the equipment for the
  `Quantity` and `Individual` modes, each unit for the `Pooled` mode.
- A draft can change, be validated or be deleted. A validated sheet is final.
- A session can't start on a decommissioned `Quantity` or `Individual`
  equipment, nor on a `Pooled` equipment without a unit that is not
  decommissioned. The decommissioned units are not inventoried.
- Starting an inventory on an equipment that has a session in progress resumes
  that session (`StartInventory`).
- A session is closed explicitly, in the three modes. The closing is refused
  while a sheet is a draft.

### Writing two aggregates

- `Inventory` doesn't change `Equipment`. The use cases do: a validated sheet
  calls `Equipment::changeQuantity()`, `changeStateTo()` or
  `changeUnitStateTo()`. These two methods find the transition of
  `EquipmentState` that leads to the target state, and do nothing when the
  state doesn't change.
- A validated sheet whose result is `out_of_service` or `in_maintenance` copies
  its comment into the status comment of the equipment or the unit (ADR 0012),
  even when the state doesn't change. A sheet with no comment and no state
  change leaves the status comment as it is. A sheet that changes the state to
  another state clears it, like a transition.
- The use case saves the equipment and the session in one transaction, through
  the port `Domain/Service/TransactionRunner`. `DoctrineTransactionRunner`
  implements it with `EntityManager::wrapInTransaction()`. Both are saved, or
  neither.
- The use case changes the equipment before it validates the sheet, so that a
  refused transition throws before any change. `InventorySheetSaver`, an
  internal service of `Application/Inventory/`, holds the steps that
  `RecordInventorySheet` and `UpdateInventorySheet` share.

### States

- `EquipmentState` gets the state `missing` ("Manquante"). `declare_missing`
  leads to it from every state but `decommissioned`, `find` leads from it to
  `in_service`, and `decommission` is allowed from it. The equipment page shows
  these transitions like the others.
- `put_out_of_service` is allowed from `in_maintenance` too.
- A unit sheet records one of three results: present (no change, or `find` for a
  missing unit), out of service or missing. Other states are refused by the
  aggregate.
- A unit that is already missing can be recorded as missing again. Its state
  doesn't change, and the unit no longer remains to inventory. Without this
  result, the only way to complete the session was to close it.
- The comment of a sheet "missing" stays on the sheet: a missing unit has no
  status comment (ADR 0012).
  The form refuses a result that no transition reaches, with
  `EquipmentState::canReach()`, so that a draft can't fail at its validation.
- Closing a session on a `Pooled` equipment marks `missing` each unit that is
  not decommissioned and has no sheet.
- The state tag of `missing` has the Bosco Red band of `out_of_service`
  (`state--missing`): DESIGN.md allows no new state colour.

### Photos

- The photos are stored with Flysystem, behind the port
  `Domain/Service/PhotoStorage`, implemented by
  `Infrastructure/Storage/FlysystemPhotoStorage`. The storage `photo.storage` is
  an S3 bucket, like in Layline: s3mock in dev (`compose.override.yaml`), the
  memory adapter in test, and the `S3_*` variables in production, with the keys
  in the vault.
- The path of a photo starts with the ids of the association and of the
  equipment, and of the unit for a `Pooled` sheet:
  `{association}/{equipment}[/{unit}]/{sheet}.{extension}`. The use cases that
  remove a unit, an equipment or a category delete the matching directories
  after the database deletion (`ON DELETE CASCADE` deletes the rows).
- A photo is stored before the transaction, and deleted when the transaction
  fails.
- The form accepts JPEG, PNG, WebP and HEIC, up to 10 MB: the validator of the
  form enforces the size of each file. The PHP limits (`upload_max_filesize`,
  `post_max_size`) are higher, in `.infra/docker/php/conf.d/app.ini`, the PHP
  settings that dev and prod share.
- `ShowInventorySheetPhoto` serves a photo with `#[IsGranted(AssociationVoter::MEMBER)]`,
  after loading the session with the `AssociationId` of the route. The bucket
  is never public, and the response is `private`.

### Unique indexes

- A partial unique index `inventory_in_progress` on `inventory (equipment_id)`
  `WHERE status = 'in_progress'` refuses a second session in progress, which
  two concurrent requests could create. The mapping writes the predicate as
  PostgreSQL normalizes it, because `doctrine:schema:validate` compares the
  text of the predicates.
- A unique index `inventory_sheet_unit` on `(inventory_id, equipment_unit_id)`
  refuses a second sheet of a unit. It doesn't apply to the sheets of the other
  modes, whose `equipment_unit_id` is null: the aggregate checks them.

### Audit log

- `Inventory` and `InventorySheet` are followed by the audit log (ADR 0013),
  with `InventoryCreated|Changed|Deleted` and
  `InventorySheetCreated|Changed|Deleted`.

## Consequences

- The history of an equipment is the list of its sessions. Removing a unit
  deletes its sheets, and deleting an equipment deletes its sessions.
- A unit that was missing comes back with a sheet "present" in a later session,
  or with the transition `find`.
- When the state of an item changes between the saving of a draft and its
  validation, the validation can be refused. The user changes the draft.
- A failure between the database commit and the deletion of a photo leaves a
  file without a row. Nothing cleans these files yet.
- Two concurrent requests that start a session on the same equipment get a
  database error for the second one, not a resumed session.
- Draft management across sessions and live work by several volunteers on one
  session are out of scope.
