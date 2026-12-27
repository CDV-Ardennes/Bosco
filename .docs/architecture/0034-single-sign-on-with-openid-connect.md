# 0034. Single sign-on with OpenID Connect

- Status: Accepted
- Date: 2026-12-18
- Amended: 2026-12-18 (names and last login from Coupée, no password, issue #91)
- Amended: 2026-12-26 (platform administration, ADR 0035)
- Amended: 2026-12-27 (impersonation, ADR 0036)

## Context

The CDV Ardennes runs Coupée, a Keycloak at https://coupee.cdv-ardennes.fr,
for its applications. Its members already have an account there. Until now,
Bosco had its own login form with a password for each user (ADR 0011). Bosco
had no page to set or reset a password.

Bosco keeps its own users: the `app_user` table holds the role and the
association of each user, which have no meaning in Coupée.

## Decision

### Coupée authenticates, Bosco authorises

- The `main` firewall uses the `oidc_login` authenticator of Symfony 8.2. It
  runs the Authorization Code flow with PKCE (S256) against the realm `coupee`,
  with the client `bosco` and the `client_secret_basic` method. It finds the
  endpoints with the discovery document of the issuer. `web-token/jwt-library`
  checks the signature of the ID token.
- The `email` claim identifies the user: the existing `UserProvider` loads the
  local user with this email. Coupée gives no role and no association. A
  person without a Bosco user can't log in, even with a Coupée account.
- `CoupeePassportListener` refuses a login when `email_verified` isn't true.
  Without this check, a person who sets the address of a Bosco user in Coupée
  could log in as this user.
- The same listener replaces the "Invalid credentials" of Symfony with « Aucun
  compte Bosco n’est lié à cette adresse e-mail. ». The person has proven to
  Coupée that they own the address, so the message tells them nothing about
  someone else.
- `form_login` and `login_throttling` are gone. Issue #91 drops the
  `password` column, `PasswordAuthenticatedUserInterface` and the password
  hashers: a user has no password in Bosco.

### Names and last login

Added for issue #91.

- A user added by an association admin (ADR 0011) has an email and a role
  only: the first name and the last name are null until the first login.
- At each login with Coupée, `RecordCoupeeLoginListener` (on `LoginSuccessEvent`)
  copies the `given_name` and `family_name` claims to the user, and records the
  date in `last_login_at`. A missing claim keeps the name already stored. The
  listener acts only when the passport has the token data of `oidc_login`: the
  login to the demo and the dev login change nothing.
- Wherever Bosco shows a user, `User::displayName()` gives the full name, or
  the email for a user without a name.
- The audit log ignores `last_login_at` (ADR 0013), so a login writes no entry.

### Pages

- `/login` (route `login`) redirects to `/oidc/start`, which sends the browser
  to Coupée. A logged-in user goes to their dashboard.
- `LoginEntryPoint` is the entry point of the firewall: a visitor of a
  protected page goes to `/login`, and back to this page after the login.
- Coupée redirects to `/oidc/check`. This URL must be registered in the client
  `bosco`, for each host.
- A failed login goes to `/connexion/echec` (route `login_failed`), in the
  layout of the former login page. It shows the reason of Bosco (no account,
  unverified email, deactivated association), or a generic message for an error
  of the flow, then « Réessayer » and the link to the contact form (ADR 0031).
- After a refusal of Bosco (no account, unverified email, deactivated
  association), the person is still logged in to Coupée, which would log the same
  account in again at each attempt. `CoupeePassportListener` keeps the ID token of the attempt in the
  session, and the failure page offers « Se connecter avec un autre compte »:
  `POST /connexion/autre-compte` (route `login_switch_account`, CSRF token
  `submit`) sends the browser to the end-session endpoint of Coupée with this
  token, and Coupée comes back to `/login`. The URL of `/login` of each host
  must be registered as a post-logout redirect URI too.
- The logout ends the session of Coupée too (`enable_end_session`): Bosco
  redirects to the end-session endpoint with the ID token, and Coupée comes
  back to `/`. The root URL of each host must be registered as a post-logout
  redirect URI. A session without an ID token, such as the demo (ADR 0033),
  goes straight to `/`. A logout during an impersonation uses the ID token of the
  super admin (ADR 0036).

### Configuration

- `.env` sets `OIDC_PROVIDER_URI` (the issuer of the realm) and
  `OIDC_CLIENT_ID`. `OIDC_CLIENT_SECRET` is in the Secret "bosco" of the
  deployment, and in `.env.dev.local` for a developer.
- Every call to Coupée goes through the HTTP client `oidc.client`.

### Development and tests

- The dev environment uses the real Coupée. `/_dev/connexion/{email}` (route
  `dev_login`, `env: 'dev'`) logs a user of the fixtures in without Coupée, for
  the end-to-end tests and the screenshots. The route doesn't exist in the
  test and prod environments.
- The functional tests keep `loginUser()`. The tests of the login use
  `tests/Support/FakeOidcProvider`, which replaces `oidc.client`. A recorded
  exchange (`#[UseRecord]`) can't replay the flow, because the ID token must
  carry the nonce of each login. The fake serves the discovery document, a key
  made for the test run, the token endpoint and the UserInfo endpoint.

## Consequences

- A new user needs a Bosco user with the same email as their Coupée account.
  The association admins add them (ADR 0011, issue #91). Issue #48 keeps the
  pages of the super admin: its invitation and its password reset are no
  longer needed.
- Bosco can't log anyone in when Coupée is down, except the demo.
- A user who changes their email in Coupée must have it changed in Bosco too,
  or they can't log in. A super admin changes it (ADR 0035).
- The MCP firewall (ADR 0021) is unchanged: the personal access tokens don't
  depend on Coupée.
