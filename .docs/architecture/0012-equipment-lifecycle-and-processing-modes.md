# 0012. Equipment lifecycle and processing modes

- Status: Accepted
- Date: 2026-12-11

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
  `EquipmentDetails`. The purchase value is an integer in euro cents.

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
- A new equipment or unit starts in `planned` or `in_service`.
  `decommissioned` is final.
- The templates list the allowed transitions with the Twig function
  `finite_reachable_transitions()`.
- `FiniteBundle` 2.0.0 calls `Console\Application::add()`, which Symfony 8
  removed, so the bundle is not registered. `config/services.yaml` defines its
  three services (the state machine, the Twig extension and the dump command).
  Register the bundle and remove these definitions when a release fixes it.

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
