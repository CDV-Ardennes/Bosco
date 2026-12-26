# 0003. Multi-tenancy

- Status: Accepted
- Date: 2026-12-10
- Amended: 2026-12-26 (platform administration, ADR 0035)

## Context

Bosco serves many French associations from one installation. Each association
manages its own equipment, bookings and members, and must never see the data of
another association. A small team of platform administrators manages every
association. The number of associations can grow to thousands, and most of them
are small.

## Decision

### Tenant model

- The tenant is the `Association` aggregate, identified by `AssociationId`.
- All associations share one PostgreSQL database and one schema. Each table of
  tenant data has an `association_id` column with a foreign key to
  `association`.
- An association has a `slug`, generated from its name when it is registered, or
  typed by the super admin (ADR 0035).
  When the slug is already used, a suffix is added (`-2`, `-3`...). The slug
  doesn't change when the association is renamed, because the URLs use it.
- An association can have an RNA number, a SIRET number, both, or none. Each
  one is unique when it is set.
- An association can be deactivated: its data stays, but its members can't use
  Bosco (ADR 0035).

### Isolation

- A repository method that reads tenant data takes an `AssociationId` argument,
  for example `UserRepository::get(AssociationId, UserId)`. The query filters on
  this id. A record of another association is reported as not found.
- No implicit global filter (Doctrine SQL filter, listener) adds the tenant
  condition. The scope is visible in the signature of each method.
- A method searches across associations only when the business rule needs it,
  and its docblock says so. Example: `UserRepository::findByEmail()`, because
  the email is unique on the whole platform and the login form doesn't know the
  association.

### Tenant resolution

- The main mechanism is a URL prefix with the slug: `/{slug}/...`.
- An association could later have a custom host. A request on this host would
  resolve to the association without the prefix. The `host` column was dropped
  on 2026-12-16, because nothing read or wrote it: the feature adds it back.
- The resolver is not part of this decision's first implementation. The routes
  and the resolver come with the first tenant-scoped controller.

### Users

- One `app_user` table holds the members of the associations and the platform
  super admins. The name `user` is a reserved word in PostgreSQL.
- A member has an `association_id`. A super admin has `association_id = NULL`.
  The domain enforces this rule: `User::forAssociation()` refuses
  `ROLE_SUPER_ADMIN`, and `User::superAdmin()` has no association. The database
  has no CHECK constraint, because Doctrine can't map one and
  `doctrine:schema:validate` would report a difference.
- A user has one role: `ROLE_USER`, `ROLE_ASSOCIATION_ADMIN` or
  `ROLE_SUPER_ADMIN`. In the role hierarchy, `ROLE_ASSOCIATION_ADMIN` and
  `ROLE_SUPER_ADMIN` both include `ROLE_USER`. `ROLE_SUPER_ADMIN` doesn't include
  `ROLE_ASSOCIATION_ADMIN`: a super admin manages the platform, and gets access
  to an association only through explicit checks.
- The email is unique on the whole platform, so a person who is a member of two
  associations needs two emails.
- Deleting an association deletes its members (`ON DELETE CASCADE`).

## Consequences

- One database is simple to operate and to migrate. The cost is that isolation
  depends on the code: a query without the `AssociationId` condition leaks data.
  Code review and the repository tests check this condition.
- Every tenant-scoped use case receives the `AssociationId` of the current
  association, and passes it to the repositories.
- Moving to one schema per association later would need a new ADR and a data
  migration.
