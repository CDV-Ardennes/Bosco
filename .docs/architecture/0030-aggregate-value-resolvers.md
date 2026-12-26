# 0030. Aggregate value resolvers

- Status: Accepted
- Date: 2026-12-16
- Amended: 2026-12-26 (platform administration, ADR 0035)

## Context

ADR 0010 gives each action its own controller class. Each action that works on
an aggregate looked it up in its repository, and turned the
`XxxException::notFound()` of the repository into a 404. The same five lines were
repeated in 38 controllers, and five controllers of the inventory also checked
that the inventory belongs to the equipment of the route. ADR 0010 says that a
later ADR can add a value resolver when this repetition grows.

Each action that shows a flash message also wrote three lines to get the flash
bag from the session.

## Decision

- An action receives the aggregates of its route as arguments typed with the
  model class: `Equipment $equipment`, `Inventory $inventory`, `Category`,
  `DefectReport`, `Maintenance`, `MaintenanceOperation`,
  `PersonalAccessToken`.
- `Infrastructure/Tenant/AggregateValueResolver` resolves these arguments with
  the `get()` of the repository, in the association of the `{slug}` of the
  route (ADR 0007). The id comes from the route attribute named after the
  argument (`{inventoryId}` for `$inventory`, `{categoryId}` for `$category`),
  or else from `{id}`. An unknown id gives a 404. An inventory must also belong
  to the equipment of `{id}`.
- The priority of the resolver is 140: after the `AssociationValueResolver`
  (150), which now looks up the association once per request, and before the
  Doctrine `EntityValueResolver` (110), which would look up the entity without
  the association.
- `Infrastructure/Tenant/PlatformValueResolver` does the same for the platform
  pages, which have no `{slug}` (ADR 0035).
- The entities inside an aggregate (a unit, a sheet) are still looked up by the
  action, because the action knows which error to give.
- `Infrastructure/Controller/Flash` adds a flash message: `$this->flash->success('key')`.

## Consequences

- An action shows the aggregates it works on in its signature, and has no
  repository to inject just to read them.
- The aggregate is looked up before the `#[IsGranted]` check of the action. A
  user who is not a member of the association gets a 404 instead of a 403 for an
  id that doesn't exist in that association. The ids are UUIDs, so this tells
  nothing useful.
- A new aggregate that a route reads needs a line in the resolver.
