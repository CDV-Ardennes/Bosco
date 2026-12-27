# 0033. Public site and demo

- Status: Accepted
- Date: 2026-12-16
- Amended: 2026-12-18 (login with Coupée, ADR 0034)
- Amended: 2026-12-18 (members of the association, issue #91)
- Amended: 2026-12-26 (platform administration, ADR 0035)
- Amended: 2026-12-27 (usage guides, ADR 0037)

## Context

Issue #49 asks for three public pages (a landing page, the features and the
pricing) and for a demo that a visitor tries without an account. Until now, `/`
redirected to the login page, so a visitor learned nothing about Bosco.

The demo runs in the production database: the association « Ski club de
Lanildut », shared by every visitor and reset every night. A reset deletes rows
in the production database, so it must never touch another association.

## Decision

### Pages

- `/` (route `landing`), `/fonctionnalites` (`features`) and `/tarifs`
  (`pricing`) are open to anyone: `access_control` gives them `PUBLIC_ACCESS`.
  They use the layout of the public pages with the header of the site
  (`public/_site_header.html.twig`): « Se connecter » for a visitor, « Mon
  espace » for a logged-in user. The contact form of ADR 0031 uses the same
  header.
- The redirection to the dashboard of the user moves from `/` to
  `/tableau-de-bord` (route `dashboard`). It is the link « Mon espace », the
  `default_target_path` of the login form, and the `start_url` of the
  installable app (ADR 0025).
- The features page shows a screenshot of each feature. `make screenshots`
  takes them with Playwright from the fixtures (`tests/E2E/screenshots/`), in
  the light and the dark theme, on a desktop and on a phone, and writes them as
  WebP in `assets/images/screenshots/`. They are committed: take them again
  when a screen changes.
- Each screenshot is two `<picture>` elements, one per theme. The CSS shows
  the one of the theme of the page: the media query of a `<source>` sees the
  theme of the device, not the theme of the theme switch. A hidden lazy image is
  not downloaded.

### The demo association

- `DEMO_ASSOCIATION` holds the slug of the demo association. Empty, the demo is
  off: the button « Essayer la démo » is hidden and `/demo` returns 404. The
  Helm chart sets it in the ConfigMap. `.env.dev` and `.env.test` set it to the
  ski club of the fixtures.
- « Essayer la démo » is a form: `POST /demo`, with the stateless CSRF token
  `submit`. The controller logs the visitor in as the first admin of the demo
  association with `Security::login()`, then opens its dashboard. Every visitor
  shares this account, and sees the changes of the others.
- A page of the demo association shows a banner. The logout of the demo goes
  back to `/`, like every logout since ADR 0034. The demo session has no ID
  token, so the logout doesn't go through Coupée.

### Restrictions of the demo

- The demo can't create a personal access token (ADR 0021): the voter attribute
  `PersonalAccessTokenVoter::CREATE` refuses it. Without a token, the demo has
  no MCP access from outside.
- The demo association sends no email: `DemoNotificationMailer` decorates the
  `NotificationMailer` of ADR 0020 and skips it. The notifications stay in
  Bosco.
- The admin of the demo is an association admin, not a super admin, so the
  platform administration refuses it already.
- The demo admin sees the members page (ADR 0011), but can't add, change or
  remove a member: the voter attribute `MemberVoter::MANAGE` refuses it.
  `DemoMemberMailer` skips the welcome email of the demo association.
- The super admins see the demo association and its users, but `PlatformVoter`
  refuses to change them, except the chat quota (ADR 0035).
- The demo shows a sample usage guide, but can't attach, replace or remove a
  guide: the voter attribute `UsageGuideVoter::MANAGE` refuses it (ADR 0037).
- The assistant is on, with a quota of 1 million tokens (ADR 0024), shared by
  every visitor.

### Demo data and reset

- `Application/Demo/CreateSkiClub` creates the ski club and its data with the
  domain constructors, the repositories and the use cases, without Foundry,
  which is installed in dev and test only. `AppStory` calls it too, so that the
  fixtures and the demo stay the same. Since ADR 0034, nobody logs in with a
  password: the users of the demo have `example.com` addresses, which no
  account of Coupée can verify.
- `bin/console app:demo:reset` (`Application/Demo/ResetDemoAssociation`)
  deletes the association, and every row of the association with it, then
  creates it again, in one transaction. Every table of an association has a
  foreign key to it with `ON DELETE CASCADE`, so a new table is reset without a
  change to the command. After the commit, the command deletes the photos of
  the old association: every path of the photo storage starts with the id of
  the association, and the new association has a new id.
- The command fails and changes nothing when `DEMO_ASSOCIATION` is empty, when
  no association has the slug, or when the new association gets another slug.
  `--create` creates the demo when no association has the slug: an operator
  runs it once, after the first deployment.
- A Kubernetes CronJob of the Helm chart (`demo-reset`) runs the command every
  night at 4:00, Paris time, with the image and the environment of the app,
  like the migration Job (ADR 0028). The worker doesn't run a scheduler: Bosco
  has no other recurring task.

## Consequences

- A wrong slug in `DEMO_ASSOCIATION` deletes a real association every night.
  Only the ConfigMap sets it, and a reviewer of the Helm chart must check it.
  The slug must be the slug of the name « Ski club de Lanildut », or the
  reset fails and rolls back.
- The demo account is shared: a visitor can delete the data that another
  visitor looks at, until the next reset. The sessions of the demo end at the
  reset, because the user is deleted.
- A visitor can upload photos to the demo. The reset deletes them every night.
- The screenshots age when a screen changes: `make screenshots` takes them all
  again, after `make reset`.
