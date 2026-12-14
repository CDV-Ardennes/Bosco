# 0023. Test strategy

- Status: Accepted
- Date: 2026-12-14

## Context

ADR 0001 describes three levels of tests: unit, integration and functional. The
real-time updates of ADR 0022 add behaviour that none of them can check: the
JavaScript of a page, the hub, and the cookie in a browser. A browser test is
slow and depends on a running stack, so the team wants it only where it is
needed.

The functional and integration tests run in a transaction that is rolled back.
The publications of ADR 0022 wait for the commit, so these tests never see them.

## Decision

### The pyramid

The levels of ADR 0001 stay, with a fourth one at the top:

- **Unit** (`tests/Unit/`): the rules of the domain and of the use cases, without
  the kernel and the database. The interfaces are PHPUnit doubles. Most tests are
  here.
- **Integration** (`tests/Integration/`): the infrastructure classes against the
  real database and the services of the kernel: repositories, mapping,
  middlewares, adapters.
- **Functional** (`tests/Functional/`): HTTP requests on the real stack, with
  `WebTestCase`. They check the pages, the access rules, the forms, and what the
  app sends outside: the emails, and the Mercure updates through a test hub.
- **End-to-end** (`tests/E2E/`): Playwright, in TypeScript, drives Chromium
  against the app of Docker Compose and its fixtures.

### What goes where

- A rule is tested at the lowest level that can check it.
- An end-to-end test is written only when a functional test can't cover the
  case: JavaScript, several browsers at the same time, the hub, a cookie that the
  browser must send. The first scenario checks the real-time updates of ADR 0022.
- A bug found by an end-to-end test gets a test at a lower level when one can
  reproduce it.

### Test doubles of external services

- The test environment replaces the Mercure hub with `tests/Support/TestHub`
  (`config/services.yaml`, `when@test`). It keeps the published updates, or
  fails like a hub that is down. The URLs, the cookie and the token factory
  stay those of the real hub. The Mailer and the photo storage already have
  their test transports (ADR 0014, ADR 0020).

### Tests that need a commit

- A test that checks work done after the commit (ADR 0022) can't run in the
  rollback transaction. It has the `#[ResetDatabase]` attribute of Foundry, and
  deletes its association in `tearDown()`, so that the next test classes start
  from an empty database (`ON DELETE CASCADE`, ADR 0003).

### Running the end-to-end tests

- `make e2e` runs the Playwright image of Microsoft, in the `playwright` service
  of `compose.override.yaml` (profile `e2e`), on the network of the host. The
  browser opens the app on its HTTPS origin, as a user does. The app must be up
  with the fixtures of `make reset`.
- The tests use the fixture accounts. The scenario starts its own session and
  closes it, so each run adds a closed session to the history of the boat. A
  session left by an interrupted run is closed at the next run.
- The CI runs them in the `e2e` job, on a fresh stack with a self-signed
  certificate, and keeps the report of a failure.

## Consequences

- The end-to-end tests are few and slow, and need Docker. `make qa` doesn't run
  them; the CI does, in its own job.
- The tests that rebuild the database are slower than the others. They are kept
  for the work that waits for a commit.
- The Playwright version is in two places: `tests/E2E/package.json` and the image
  of the `playwright` service. Both change together.
