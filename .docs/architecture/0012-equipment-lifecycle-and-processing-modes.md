# 0012. Equipment lifecycle and processing modes

- Status: Accepted
- Date: 2026-12-11
- Amended: 2026-12-14 (value of the equipment, issue #38)
- Amended: 2026-12-15 (initial states, notes of a unit, issue #47)
- Amended: 2026-12-26 (storage locations, issue #87)

## Context

An association records its equipment in categories. The processing mode of the
category says how the equipment is tracked: a quantity of items that are not
identified (`Quantity`), identified units such as the life jackets "M1" and
"M2" (`Pooled`), or one unique item (`Individual`).

Each piece of equipment has a lifecycle: planned, in service, out of service, in
maintenance, decommissioned. Some changes of state are allowed and others are
not. The team maintains `yohang/finite`, a small state machine library that
reads its transitions from a PHP enum, and wants to use it here.

ADR 0004 lists the libraries that the domain depends on. ADR 0009 checks
uniqueness rules in the form validation, with no unique index.

## Decision

### One aggregate for the three modes

- `Equipment` is the aggregate root. Its table `equipment` has the attributes
  of every mode, and the columns of one mode are null for the other modes:
  `quantity` for `Quantity`, `serial_number` for `Individual`.
- Each mode has a named constructor: `Equipment::quantity()`,
  `Equipment::pooled()`, `Equipment::individual()`. A named constructor refuses
  a category of another mode. The equipment takes its association from its
  category.
- The equipment reads its processing mode from its category. The category of an
  equipment doesn't change after the creation.
- A method that belongs to one mode (`changeQuantity()`, `addUnit()`...) throws
  an `EquipmentException` for the other modes.
- The units of a pooled equipment are `EquipmentUnit` child entities, in the
  table `equipment_unit`. Only `Equipment` creates, changes and removes them.
- The attributes that every mode shares are passed as one value object,
  `EquipmentDetails`. The prices are integers in euro cents.

### Lifecycle with Finite

- `EquipmentState` is a backed enum that implements `Finite\State`. Its
  `getTransitions()` method is the only definition of the transitions.
- The domain depends on `yohang/finite`, in addition to the libraries of
  ADR 0004. Finite has no service dependency.
- `Equipment::applyTransition()` and `Equipment::applyUnitTransition()` receive
  the `Finite\StateMachine` as an argument, like a port (ADR 0004). They convert
  a refused transition to an `EquipmentException` and set `updatedAt`. The use
  cases get the `StateMachine` service by autowiring.
- The state lives on the equipment for the `Quantity` and `Individual` modes,
  and on each unit for the `Pooled` mode. The `state` column of a pooled
  equipment is null.
- A new equipment or unit starts in `planned`, `in_service`, `missing` or
  `out_of_service` (`EquipmentState::initialStates()`). The last two were added
  for issue #47: an inventory that comes from a spreadsheet already has missing
  and unusable items. The equipment form and the unit form offer the four
  states. `in_maintenance` and `decommissioned` are reached by a transition
  only. `decommissioned` is final.
- The templates list the allowed transitions with the Twig function
  `finite_reachable_transitions()`.
- `FiniteBundle` is registered for all environments. It needs
  `yohang/finite` 2.0.2 or later, because 2.0.0 and 2.0.1 call
  `Console\Application::add()`, which Symfony 8 removed.

### Status comment

- An equipment (`Quantity` and `Individual` modes) and a unit (`Pooled` mode)
  have a status comment: why they are out of service or in maintenance, such as
  "Je resserre la vis de la barre". The column `status_comment` is a nullable
  `TEXT`.
- The comment belongs to the current state: it is not null only in
  `out_of_service` and `in_maintenance` (`EquipmentState::acceptsStatusComment()`).
- `send_to_maintenance` and `put_out_of_service` take an optional comment.
  Every transition replaces the comment with its own, or clears it:
  `return_to_service` clears it. A comment on another transition is refused
  with an `EquipmentException`. A comment is trimmed, and an empty comment is no
  comment.
- An equipment or a unit that starts in `out_of_service` can have a status
  comment from its creation (`EquipmentState::initialStatusComment()`). A
  comment with another initial state is refused. The equipment form and the
  unit form have an optional comment field, checked by the same rule.
- Only the current comment is stored. The audit log keeps the past values,
  because it records the change set of each column (ADR 0013).
- In the web pages, the buttons of the two transitions open a native
  `<dialog>` with the comment field (`status_comment_controller.js`). Without
  JavaScript, the button posts with no comment. The equipment page shows the
  comment under the state tag.

### Notes of a unit

This section was added on 2026-12-15 for issue #47.

- A unit has optional notes, the nullable `TEXT` column `notes` of
  `equipment_unit`: what the unit has of its own, such as its size, its colour
  or its condition. The notes are trimmed, and empty notes are no notes.
- The unit form sets them. The form that edits a unit changes its price at
  arrival and its notes (`Equipment::describeUnit()`, use case
  `UpdateEquipmentUnit`). The equipment page shows them under the label of the
  unit.

### Custom attributes

This section was added on 2026-12-15 for issue #52. ADR 0027 describes the
custom attributes.

- A category declares typed attributes, and its equipment holds the values, in
  every processing mode.
- In the Pooled mode, each unit can have its own values. A unit value replaces
  the value of the equipment for this unit, and a unit with no value takes the
  value of its equipment (`EquipmentUnit::effectiveAttributeValue()`). The
  Quantity and Individual modes have values on the equipment only.
- The form that edits a unit changes its attribute values too
  (`Equipment::changeUnitAttributeValues()`).

### Storage locations

This section was added on 2026-12-26 for issue #87. The location of an equipment
was a free text: two members could write "Hangar" and "hangar" for one place.

- `StorageLocation` is an aggregate: an association and a name, in the table
  `storage_location`. The name is unique in the association, without regard to
  case. Only the form checks this rule, as ADR 0009 decides, with
  `#[UniqueStorageLocationName]`. The import finds a location by its name before
  it creates one (ADR 0021).
- The admins of the association create, rename and delete the locations
  (`AssociationVoter::ADMIN`). Every member reads them, and picks one in the
  equipment form and in the unit form.
- An equipment and a unit each have an optional location
  (`storage_location_id`) and an optional free text, `location_detail`, such as
  "Rack 01". A quantity equipment has one location for its whole quantity.
- `EquipmentUnit::effectiveStorageLocation()` gives the location of the unit, or
  the one of its equipment. `EquipmentUnit::effectiveLocationDetail()` gives the
  detail of the unit, or the one of its equipment. The detail of the equipment
  doesn't apply to a unit that has its own location, because "Rack 01" of the
  "Voilerie" means nothing in the "Remorque".
- `Equipment` refuses a location of another association.
- An equipment is found in a location (`EquipmentSearch::$storageLocationId`)
  when the equipment or one of its units references the location. A pooled
  equipment is then also found in its own location when all its units are
  somewhere else, and the page of the location says that no unit is there. The
  page thus shows everything that prevents the deletion of the location.
- `DeleteStorageLocation` refuses to delete a location that equipment or units
  reference, with their number (`StorageLocationInUse`). The foreign keys have no
  `ON DELETE` action, so the database refuses it too. Deleting an association
  still deletes its locations: PostgreSQL checks these keys at the end of the
  statement, after the equipment and the units are deleted.
- The migration turned each text into a location of its association. The texts
  that differed only by case or by outer spaces became one location, with the
  most used spelling.

### Rules between categories and equipment

- Deleting a category deletes its equipment and their units
  (`ON DELETE CASCADE`), like deleting an association deletes its categories.
- The processing mode of a category that has equipment cannot change.
  `UpdateCategory` checks it with `EquipmentRepository::existsInCategory()`, and
  the category form disables the field.

### Unique unit labels

- The label of a unit is unique in its equipment, trimmed and without regard to
  case. Two pieces of equipment can both have a unit "M1".
- Unlike the rule of ADR 0009, the aggregate checks this rule, because it holds
  all its units: `Equipment::addUnit()` refuses a duplicate. The unit form
  checks it too, with `Equipment::hasUnitLabel()`, to show the error on the
  field.
- A unique index on `(equipment_id, label)` refuses an exact duplicate that two
  concurrent requests could save. It doesn't compare without regard to case.

### Value of the equipment

This section was added on 2026-12-14 for issue #38. An association needs the
value of its equipment for its insurance, its accounts and its purchase plans.

- The price at arrival is the value of one item when it entered the inventory.
  It is optional and not negative. It replaces the purchase value of the first
  version: the column `purchase_value` is renamed `price_at_arrival`, and the
  data is kept. It is the price of one item in every processing mode.
- A unit of a pooled equipment has its own optional price at arrival. A unit
  with no price takes the price of its equipment
  (`EquipmentUnit::effectivePriceAtArrival()`).
- An equipment has an optional yearly decrease, the value object
  `YearlyDecrease`: a percentage from 0 to 100 with at most two decimals,
  stored as `NUMERIC(5, 2)` with the DBAL type `yearly_decrease`. The value
  object holds the percentage × 100 as an integer, so the computation uses
  integers only. The form field is a text field, because `NumberType` would
  round a third decimal instead of refusing it.
- The decrease is linear. Each full year since the inventory entry date removes
  the percentage of the price at arrival, rounded half up to the cent, and the
  value never goes below 0. A year is full on the anniversary of the entry date.
  The units use the decrease and the entry date of their equipment, each on its
  own price.
- The current value is computed with the clock (ADR 0004), never stored:
  `Equipment::currentValue()` and `EquipmentUnit::currentValue()`.
- An equipment has an optional estimated replacement price: what one item would
  cost today. It is an indication, shown on the equipment page only. The
  current value doesn't use it.
- The valuation screen (`/{slug}/materiel/valorisation`) is for the admins of
  the association. The namespace `Domain/Valuation/` builds its rows:
  `EquipmentValuation` for one equipment, `CategoryValuation` for the subtotals
  and `AssociationValuation` for the total. `EquipmentRepository::listForValuation()`
  loads the equipment with their categories and units in one query.
- An item counts in the valuation in every state except planned and
  decommissioned. The quantity is 1 for the individual mode, the quantity of the
  equipment for the quantity mode, and the number of counted units for the
  pooled mode. An equipment with no counted item is not listed.
- An item with no price is counted in the quantity and adds nothing to the
  totals. The screen gives the number of equipment with an incomplete value.

## Consequences

- A query on `equipment` must know the mode to read the nullable columns. The
  aggregate keeps them consistent, and the database doesn't check them.
- Adding a fourth processing mode needs a named constructor, its columns and
  its form fields.
- Changing the processing mode of a category with equipment would need a
  conversion of the equipment. It is not possible for now.
- The lifecycle of a pooled equipment is the sum of the states of its units.
  Booking and availability, which come later, will read the states of the units.
- The transitions are tested with the real `StateMachine` in the unit tests,
  because it is a library class and not an interface of the project.
- The current value changes every day without a write to the database. A
  report that needs the value at a past date must pass that date to
  `YearlyDecrease::valueAfter()`.
- The valuation screen loads every equipment and unit of the association in one
  request, with no pagination. A very large inventory would need an aggregate
  query instead.
