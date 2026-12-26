# 0007. Tenant resolution

- Status: Accepted
- Date: 2026-12-10
- Amended: 2026-12-26 (platform administration, ADR 0035)

## Context

ADR 0003 says that the main mechanism to find the current association is a URL
prefix with the slug (`/{slug}/...`), and that an association can also have a
custom host. ADR 0003 leaves the resolver to the first tenant-scoped
controller. The equipment categories bring the first tenant-scoped controller.

The Doctrine `EntityValueResolver` is enabled. Even with `auto_mapping: false`,
it looks up an entity argument with the `{id}` attribute of the route. In a
route like `/{slug}/categories/{id}`, `{id}` is the id of the category, so the
Doctrine resolver would look up the association with the wrong id.

## Decision

- A tenant-scoped route starts with `/{slug}`. The `#[Route]` attribute of each
  tenant-scoped controller class has the prefix.
- A controller action receives the current association as an argument typed
  `Association`. `Infrastructure/Tenant/AssociationValueResolver` resolves this
  argument from the `slug` attribute of the route, with
  `AssociationRepository::getBySlug()`.
- An invalid or unknown slug gives a 404, and so does the slug of a deactivated
  association (ADR 0035).
- The resolver has the priority 150, higher than the priority of the Doctrine
  `EntityValueResolver` (110), so the resolver runs first. The Doctrine resolver
  stays enabled.
- The action passes `$association->id` to the use cases and to the repositories,
  as ADR 0003 asks.
- The custom host is not resolved yet, and the association has no `host`
  column. A later ADR will decide how routes and URL generation work on a custom
  host.

## Consequences

- The slug is visible in each tenant-scoped URL and in each call to
  `path()`/`generateUrl()`, which must pass the `slug` parameter.
- An action that needs the association declares it as an argument. Nothing is
  stored in a global service, so the tenant scope stays visible in the code.
- Adding the custom host later changes the routes and the URL generation, but
  not the controllers that receive an `Association` argument.
