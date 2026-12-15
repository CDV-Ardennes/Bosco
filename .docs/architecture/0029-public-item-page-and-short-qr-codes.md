# 0029. Public item page and short QR codes

- Status: Accepted
- Date: 2026-12-15

## Context

Issue #66. The QR code of an item opens the public defect report form (ADR
0017). Its URL holds the slug of the association and one or two UUIDs: about 100
characters. The QR code is dense, so it needs a large sticker, and it reads badly
once the sticker wears out.

A visitor who scans a QR code also wants to know the state of the item before
reporting a defect. A boat that is already out of service doesn't need a new
report.

## Decision

### Public page

- `ShowPublicItem` serves the public page of an equipment at
  `/{slug}/fiche/{id}`, and of a unit at `/{slug}/fiche/{id}/{unitId}`.
  `access_control` gives `PUBLIC_ACCESS` to `^/[^/]+/fiche/`. Like the form, the
  controller has no `#[IsGranted]`.
- The page shows the name of the association, the name of the equipment, the
  label of the unit, the state and the status comment. Nothing else is public.
  A pooled equipment without a unit has no state of its own, so the page shows
  no state.
- The « Signaler un problème » button opens the form of ADR 0017, for the same
  equipment or unit. The page has no button when `DefectReport::canReport()`
  refuses the item, for example a decommissioned item.
- A member of the association also sees a « Voir dans Bosco » link to the
  equipment page. The controller checks `AssociationVoter::MEMBER`.
- The public pages share `templates/public/_layout.html.twig`.

### Short code of a unit

- Each unit has a `ShortCode`: 6 characters of the Crockford base32 alphabet in
  uppercase (`0-9` and `A-Z` without `I`, `L`, `O` and `U`). This gives about
  10^9 codes. The column is `equipment_unit.short_code`, `CHAR(6)`.
- The code is unique across all associations, because the short URL has no
  slug. A unique index enforces it. This differs from ADR 0009 on purpose: ADR
  0009 is about the values that users type, and Bosco generates this code.
- The constructor of `EquipmentUnit` draws the code with `random_int()`. The
  code never changes. Every path that creates a unit (the form, the MCP tools,
  the CSV import, the fixtures) goes through `Equipment::addUnit()`.
- Before the flush, `DoctrineEquipmentRepository::save()` looks for the codes
  of the new units in the database and among the other new units. A unit whose
  code is taken draws a new one, until every code is free.
- The migration gives a code to each existing unit with a PL/pgSQL loop, then
  sets `NOT NULL` and creates the index.
- An equipment has no short code. Its QR code holds the URL of its public page.

### Short route and short host

- `RedirectShortCode` answers `/U/{code}` with a 302 to the public page of the
  unit. `access_control` gives `PUBLIC_ACCESS` to `^/U/`. Association slugs are
  lowercase, so `U` is never a slug.
- The route accepts the exact code only: 6 characters of the alphabet, in
  uppercase. Any other code answers 404. The code of a decommissioned unit still
  redirects, and the public page shows its state.
- The optional environment variable `SHORT_URL_HOST` gives the short host, for
  example `B.EXAMPLE.FR`. It is empty in `.env` and in the Helm ConfigMap.
- On the short host, the redirection goes to `DEFAULT_URI`, the main host. The
  sessions, the CSRF tokens and the cookies then stay on one host. On the main
  host, the redirection goes to a path on the same host.
- The listener `RestrictShortHost` runs before the router and the firewall. On
  the short host, it answers 404 for every path except `/U/{code}`.

### QR codes

- `QrCodeUrl` gives the URL of each QR code, and `ShowEquipmentQrCode` encodes
  it. The QR code of a unit holds `HTTPS://{SHORT_URL_HOST}/U/{code}`, or the
  same route on the host of the request when `SHORT_URL_HOST` is empty. The QR
  code of an equipment holds the URL of its public page.
- The short URL is in uppercase. Schemes and hosts are case-insensitive, so the
  URL still works. The encoder then uses the alphanumeric mode of QR codes,
  which needs fewer modules than the byte mode.
- The routes of the form don't change. The QR codes printed before this ADR
  still open the form.

### Out of scope

Short codes for equipment, the production short domain (DNS, certificate,
`HTTPRoute`), the code printed on the sticker, typing tolerance (lowercase, `I`
or `L` read as `1`), a rate limit on the short route, and the custom host of an
association (ADR 0007).

## Consequences

- The QR code of a unit holds about 30 characters instead of about 100, so it
  has fewer modules and reads better on a small or worn sticker.
- A short code can be guessed: anyone who tries codes finds public pages. These
  pages show the same data as the form, which is already public.
- The short host needs its own DNS record, certificate and `HTTPRoute` before
  production can set `SHORT_URL_HOST`.
- A unit created by Foundry outside `EquipmentRepository::save()` skips the
  check. With 10^9 codes, a collision in the fixtures is very unlikely, and the
  unique index would report it.
