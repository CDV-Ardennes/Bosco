# 0035. Platform administration

- Status: Accepted
- Date: 2026-12-26
- Amended: 2026-12-27 (impersonation, ADR 0036)

## Context

The platform pages (`/admin`, ADR 0011) listed the associations and changed
their chat quota (ADR 0024). An association was created by the fixtures or by
hand in the database. The admins of an association manage its members since
issue #91, but nobody could give a new association its first admin, or help an
association whose only admin has left.

Issue #48 asks for the pages that create, edit and deactivate the associations,
and that manage every user of the platform.

## Decision

### Pages

- The pages are written by hand, like the other pages: controllers (ADR 0010),
  use cases, forms on data objects (ADR 0005) and the Bosco templates. There is
  no admin generator.
- The associations are at `/admin/associations`, and the users at
  `/admin/utilisateurs`. Every controller has
  `#[IsGranted('ROLE_SUPER_ADMIN')]`, and the name of every route starts with
  `admin_`.
- `Infrastructure/Tenant/PlatformValueResolver` gives an action its
  `Association` or its `User` from the `{id}` of the route, in the whole
  platform. It acts only on the routes whose name starts with `admin_`. Its
  priority (160) is higher than the priority of the resolvers of ADR 0007 and
  ADR 0030, which need a `{slug}`.
- `UserRepository::getById()` and `UserRepository::search()` read every user of
  the platform. Only the platform pages use them (ADR 0003).

### Changes

- `Infrastructure/Security/PlatformVoter` grants the changes to the super
  admins: `PLATFORM_ASSOCIATION_MANAGE`, `PLATFORM_MEMBER_ADD` and
  `PLATFORM_USER_MANAGE`. `MemberVoter` stays for the admins of an association,
  so a super admin still can't open `/{slug}/membres`.
- The demo (ADR 0033) is visible, but the voter refuses its changes, because the
  reset replaces it every night. The chat quota is an exception: a super admin
  can lower it to stop the costs of the visitors before the reset.
- `RegisterAssociation` saves the association and its first admin in one
  transaction, then sends the welcome email.
- `ChangeMemberRole` and `RemoveMember` receive the actor and the member as
  `User` objects. The actor is an admin of the association or a super admin: the
  controllers check it. The rules of ADR 0011 stay: the last admin of an
  association can't be demoted nor removed, and nobody removes themself. Because
  of the second rule, the platform always keeps a super admin.
- The role form offers the two roles of a member. The role of a super admin
  never changes, and a user can't move to another association.

### Email of a user

- The email links a user to their Coupée account (ADR 0034). A super admin can
  change it, for example when the person changed it in Coupée. The user keeps
  their id, and so their access tokens, conversations and history. The admins of
  an association can't change an email.
- An open session of this user ends at its next request, because the session
  finds the user by the old email.
- A super admin can change their own email. Their session stays open: Symfony
  writes the changed user in the session at the end of the request. They can
  correct a typing mistake before they log out, and the page warns them.

### Deactivation

- `association.deactivated_at` is null for an active association. The
  deactivation deletes nothing, and the reactivation sets it back to null.
- `ActiveAssociationUserChecker` refuses the members of a deactivated
  association on the `main` and `mcp` firewalls. It covers the login, the open
  sessions (`user_checker_on_refresh`), the personal access tokens (ADR 0021)
  and the internal token of the chatbot (ADR 0024).
- `CoupeePassportListener` runs before the listener of Symfony that calls the
  user checker, so it calls the checker itself. The person gets the message
  « Votre association est désactivée. » and « Se connecter avec un autre
  compte », like after the other refusals of ADR 0034.
- `UserRepository::findByEmail()` loads the association in the same query,
  because the checker reads it at each request.
- `AssociationValueResolver` answers 404 for a deactivated association. This
  covers the public pages of the items and the defect report form.
  `RedirectShortCode` checks the association too, because the short URLs have no
  slug (ADR 0029).
- A deactivated association gets no new member, because the person would receive
  the welcome email and could not log in. The super admin can still change or
  remove its users. Its slug, RNA, SIRET and the emails of its users stay taken.

### Slugs

- A super admin can type the slug when they create an association. When the
  field is empty, `SlugGenerator` makes it from the name (ADR 0003). The slug
  never changes after the creation.
- `Infrastructure/Slug/ReservedSlugs` lists the slugs that no association can
  have: the first part of each platform URL, and the folders of `public/`. The
  generator and the `#[AvailableSlug]` constraint use the list.
  `ReservedSlugsTest` compares the list with the routes.
- The pattern of the `mcp` firewall is `^/mcp(/|$)`. The former `^/mcp` also
  took the pages of an association whose slug starts with `mcp`.
- The form checks that the slug, the RNA, the SIRET and the email are free
  (ADR 0009). The unique indexes of the database refuse a duplicate that two
  requests send at the same time.

### Out of scope

- The first super admin of an installation is created by hand.
- The permanent deletion of an association: a request to erase personal data is
  handled by hand.
- A page for the audit log, and the custom host of an association (ADR 0007).
  ADR 0036 adds the impersonation, which was out of scope too.

## Consequences

- A new platform URL needs its first part in `ReservedSlugs`: the test fails
  without it. An association that already has this slug must be handled by hand.
- A new platform page needs a route name that starts with `admin_`, and
  `#[IsGranted('ROLE_SUPER_ADMIN')]`.
- A new public page of an association must use the `Association` argument, or
  check `Association::isActive()` itself.
- A member of a deactivated association who opens a protected page goes through
  Coupée, then to the failure page.
