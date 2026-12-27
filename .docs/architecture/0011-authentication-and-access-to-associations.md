# 0011. Authentication and access to associations

- Status: Accepted
- Date: 2026-12-10
- Amended: 2026-12-18 (ADR 0034 replaces the login section)
- Amended: 2026-12-18 (the association admins manage the members, issue #91)
- Amended: 2026-12-26 (platform administration, ADR 0035)
- Amended: 2026-12-27 (impersonation, ADR 0036)

## Context

Until now, Bosco had no login. Any visitor could open the pages of any
association, because the tenant-scoped routes only resolve the association from
the `/{slug}` prefix (ADR 0007). ADR 0003 says that a super admin gets access to
an association only through explicit checks, but no check existed.

The users need to log in with their email and password, and each user needs a
home page: the dashboard of their association, or the platform pages for a super
admin.

## Decision

### Login

ADR 0034 replaces this section: the users log in with Coupée, the SSO of the
CDV Ardennes, and the login form is gone. The rules below were the first
version.

- The `main` firewall uses `form_login` on `/login`, and `logout` on `/logout`.
  The login page is global, not under `/{slug}`: the email is unique on the
  whole platform (ADR 0003), so the login form doesn't need the association.
- The login form and the logout form are protected by the stateless CSRF tokens
  `authenticate` and `logout`. A browser sends the `Sec-Fetch-Site` or `Origin`
  header with a form POST, so the forms work without JavaScript.
- The logout is a POST form, rendered with the `logout_button()` Twig function.
- `login_throttling` limits the failed attempts for each email and IP address
  (`symfony/rate-limiter`).
- `access_control` gives public access to `/login` and requires `ROLE_USER` on
  every other path.

### Access to the pages

- `/` redirects a member to the dashboard of their association
  (`/{slug}/tableau-de-bord`), and a super admin to the platform dashboard
  (`/admin`).
- Each tenant-scoped controller has
  `#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]` on its class.
  `Infrastructure/Security/AssociationVoter` grants access only to a member of
  this association.
- A super admin has no association, so the voter denies them access to the
  tenant-scoped pages. A super admin manages the platform from `/admin`. To work
  in an association, they log in as one of its users (ADR 0036).
- The platform controllers have `#[IsGranted('ROLE_SUPER_ADMIN')]` on their
  class. `access_control` doesn't protect `^/admin` by path, because an
  association with the slug `admin` would then be refused to its members. Since
  ADR 0035, no association can have this slug.

### Members of an association

Added for issue #91. Until then, only the fixtures created users.

- The admins of an association manage its members at `/{slug}/membres`: the
  list, `/{slug}/membres/new` to add a member, and `/{slug}/membres/{id}` to
  change the role of a member or to remove them. The list and the page of a
  member have `#[IsGranted(AssociationVoter::ADMIN)]`. The link to the list is
  in the menu of the club block (ADR 0025).
- The changes need `MemberVoter::MANAGE` (`MEMBER_MANAGE`): an admin of this
  association, outside the demo (ADR 0033).
- A new member has an email and a role (member or admin). The association is
  the one of the admin. The email is unique on the whole platform (ADR 0003):
  the `#[UniqueEmail]` constraint of the form refuses a used email with the
  same message, whatever the association of its user, so the message tells
  nothing about another association (ADR 0009).
- Bosco sends a welcome email to the new member, with the link to `/login`
  (ADR 0034). The email is sent synchronously, after the member is saved. When
  Mailer fails, the error is logged and the member stays.
- A user can't change their own role, nor remove themself. The last admin of
  the association can't be demoted nor removed. The `User` entity checks these
  rules, with the number of admins that the use case gives.
- A removal asks for a confirmation in a `<dialog>`, which the button opens
  with the invoker commands of HTML (`commandfor`, `command="show-modal"`),
  without JavaScript. The removal deletes the user: the database keeps the
  audit log entries, the maintenances and the inventories without them, and
  deletes their access tokens and conversations.
- A person who belongs to two associations still needs two accounts, with two
  emails. The admin of an association can't change the email of a member: a super
  admin does it (ADR 0035).

### Navigation

- The layout has a left sidebar with two levels. The second level uses
  `<details>`/`<summary>`, which needs no JavaScript. A footer at the bottom of
  the sidebar shows the user and the logout button.
- The items depend on the user: the pages of their association for a member,
  the platform pages for a super admin. The template takes the association from
  the user, because a member can only open the pages of their own association.
- The links use the `/{slug}` prefix. The custom host of an association is
  still not resolved (ADR 0007).

## Consequences

- A new tenant-scoped controller must have the `#[IsGranted]` attribute. Without
  it, every logged-in user can open the page. The functional tests check the
  403 for each tenant-scoped page.
- A functional test logs in with `$client->loginUser()` before it requests a
  protected page.
- A person who is a member of two associations needs two accounts, as ADR 0003
  already says.
- When the custom host is added, the login and the session cookie must also work
  on that host.
