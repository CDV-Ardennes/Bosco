# 0036. Impersonation

- Status: Accepted
- Date: 2026-12-27

## Context

A super admin has no association, so they can't open the pages of one
(ADR 0011). When a volunteer asks for help, the super admin can't see what the
volunteer sees. ADR 0011 left room for an explicit way to work in an
association, and ADR 0035 left the impersonation out of its scope.

Issue #94 asks that a super admin logs in as a user of an association, fixes the
problem, and goes back to `/admin`. The audit log must keep who really acted.

## Decision

### Start and end

- The `main` firewall uses `switch_user` of Symfony. Its `path` option limits
  the switch to one route, `POST /admin/utilisateurs/impersonation`
  (`admin_user_impersonation`), and `enable_csrf` asks for the stateless CSRF
  token `switch_user`. A link or a form on another site can't start an
  impersonation. No other URL reads the `_switch_user` parameter.
- The same route starts and ends the impersonation: the body has the email of
  the user, or `_exit`. The email is not in the URL. The firewall answers before
  the `ImpersonateUser` controller, which declares the route and answers 400 to a
  request without a user.
- The page of a user in `/admin` has the button « Se connecter en tant que ». The
  super admin arrives on the dashboard of the association.
- `PlatformVoter::IMPERSONATE` checks the user. It accepts the members and the
  admins of an active association. It refuses a super admin, a user of a
  deactivated association (ADR 0035) and a user of the demo (ADR 0033), which is
  open to everyone. An unknown email gives a 403 too.

### During an impersonation

- `templates/layout/_impersonation_banner.html.twig` shows the name of the user
  and the button that goes back to `/admin`. The layout of the app and the layout
  of the public pages include it.
- The super admin has the rights of the user and can change data, with two
  exceptions:
  - They can't create a personal access token (`PersonalAccessTokenVoter`),
    because the token would still work after the impersonation (ADR 0021). They
    can revoke one.
  - The assistant is off (ADR 0024): the conversations of the user are private,
    and the messages would use the quota of the association. The panel is hidden,
    `ChatGuard` answers 404, and the cookie of the Mercure hub doesn't grant the
    chat topic of the user (ADR 0022).
- The impersonation is not a login with Coupée: the last login and the names of
  the user don't change (ADR 0034).
- The code recognizes an impersonation with the `IS_IMPERSONATOR` attribute of
  Symfony, or with the `SwitchUserToken` in a voter.

### Audit log

- `audit_log.impersonator_id` is the super admin who acts as the actor. It is
  null without an impersonation, and has a foreign key with
  `ON DELETE SET NULL`, like `actor_id`. `LifecycleEventListener` reads it from
  the original token, and `LifecycleEvent` carries it.
- The start and the end write `user.impersonation_started` and
  `user.impersonation_ended`. The user is the actor and the target, and the super
  admin is the impersonator. One filter on `impersonator_id` gives everything
  that a super admin did as a user.
- Doctrine saves no entity at the start and at the end, so there is no lifecycle
  event (ADR 0013). `RecordImpersonationListener` listens to `SwitchUserEvent`
  and `LogoutEvent`, and calls the use case `RecordImpersonation`, which writes
  the entry with `AuditLogRepository::save()`.
- Symfony dispatches the event before it changes the session: when the entry
  can't be written, the impersonation doesn't start.

### Logout

- « Se déconnecter » ends the impersonation, the session of Bosco and the session
  of Coupée of the super admin (ADR 0034).
- `OidcEndSessionListener` of Symfony reads the ID token from the token of the
  session, and a `SwitchUserToken` doesn't have it.
  `ImpersonationLogoutListener` runs before it and copies the ID token of the
  original token.

## Consequences

- An impersonation can have a start without an end in the audit log: the session
  expired, or Symfony closed it because the user was removed, their email changed
  or their association was deactivated.
- The members of the association don't know that a super admin acted as one of
  them. Bosco sends no message, and no page shows the audit log yet.
- After the end, the cookie of the hub still grants the topics of the association
  until it expires, one hour at most. The updates of these topics carry ids only.
- A new feature that shows private data of a user, or that gives an access that
  lasts after the session, must check `IS_IMPERSONATOR`.
- A new entry of the audit log that doesn't come from a lifecycle event must set
  the impersonator itself.
