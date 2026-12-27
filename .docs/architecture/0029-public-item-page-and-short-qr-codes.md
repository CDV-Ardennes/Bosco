# 0029. Public item page and short QR codes

- Status: Accepted
- Date: 2026-12-15
- Amended: 2026-12-16 (short code of an equipment, units on the public page)
- Amended: 2026-12-26 (location of the item, issue #87)
- Amended: 2026-12-27 (usage guide of the equipment, ADR 0037)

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
  label of the unit, the state, the status comment, the location with its
  detail, and the usage guide of the equipment (ADR 0037). Nothing else is
  public.
  A pooled equipment without a unit has no state of its own, so the page shows
  no state. Instead, it lists the units that are not decommissioned, sorted by
  label. Each line has the label, which links to the public page of the unit,
  and the state tag.
- Issue #87 made the location public: a person who finds an item can bring it back
  to its place. The page of a unit shows its effective location and detail
  (ADR 0012). Anyone who has the QR code or guesses a short code reads where the
  item is stored, so an association must not write a secret, such as the code of
  a lock, in the detail.
- The « Signaler un problème » button opens the form of ADR 0017, for the same
  equipment or unit. The page has no button when `DefectReport::canReport()`
  refuses the item, for example a decommissioned item.
- A member of the association also sees a « Voir dans Bosco » link to the
  equipment page. The controller checks `AssociationVoter::MEMBER`.
- The public pages share `templates/public/_layout.html.twig`.

### Short code of an equipment and of a unit

- Each equipment and each unit has a `ShortCode`: 6 characters of the Crockford
  base32 alphabet in uppercase (`0-9` and `A-Z` without `I`, `L`, `O` and `U`).
  This gives about 10^9 codes. The columns are `equipment.short_code` and
  `equipment_unit.short_code`, `CHAR(6)`.
- The code is unique across all associations, because the short URL has no
  slug. A unique index on each column enforces it. This differs from ADR 0009 on
  purpose: ADR 0009 is about the values that users type, and Bosco generates
  this code.
- The codes of equipment and the codes of units are two separate sets: an
  equipment and a unit can have the same code, because their short URLs have
  different prefixes (`/E/` and `/U/`).
- The constructors of `Equipment` and `EquipmentUnit` draw the code with
  `random_int()`. The code never changes. Every path that creates an equipment
  goes through one of the named constructors of `Equipment`, and every path that
  creates a unit (the form, the MCP tools, the CSV import, the fixtures) goes
  through `Equipment::addUnit()`.
- Before the flush, `DoctrineEquipmentRepository::save()` looks for the code of
  a new equipment in the `equipment` table, and for the codes of the new units
  in the `equipment_unit` table and among the other new units. An item whose
  code is taken draws a new one, until every code is free.
- The migrations give a code to each existing equipment and unit with a
  PL/pgSQL loop, then set `NOT NULL` and create the index.

### Short route and short host

- `RedirectShortCode` answers `/E/{code}` with a 302 to the public page of the
  equipment, and `/U/{code}` with a 302 to the public page of the unit.
  `access_control` gives `PUBLIC_ACCESS` to `^/[EU]/`. Association slugs are
  lowercase, so `E` and `U` are never slugs.
- The route accepts the exact code only: 6 characters of the alphabet, in
  uppercase. Any other code answers 404. The code of a decommissioned unit still
  redirects, and the public page shows its state.
- The optional environment variable `SHORT_URL_HOST` gives the short host, for
  example `B.EXAMPLE.FR`. It is empty in `.env` and in the Helm ConfigMap.
- On the short host, the redirection goes to `DEFAULT_URI`, the main host. The
  sessions, the CSRF tokens and the cookies then stay on one host. On the main
  host, the redirection goes to a path on the same host.
- The listener `RestrictShortHost` runs before the router and the firewall. On
  the short host, it answers 404 for every path except `/E/{code}` and
  `/U/{code}`.

### QR codes

- `QrCodeUrl` gives the URL of each QR code, and `ShowEquipmentQrCode` encodes
  it. In the PDF documents (ADR 0032), the Twig function `item_qr_code()`
  encodes it. The QR code of an equipment holds `HTTPS://{SHORT_URL_HOST}/E/{code}`, and
  the QR code of a unit holds `HTTPS://{SHORT_URL_HOST}/U/{code}`. When
  `SHORT_URL_HOST` is empty, the QR code holds the same route on the host of the
  request.
- The short URL is in uppercase. Schemes and hosts are case-insensitive, so the
  URL still works. The encoder then uses the alphanumeric mode of QR codes,
  which needs fewer modules than the byte mode.
- The routes of the form don't change. The QR codes printed before this ADR
  still open the form.

### Out of scope

The production short domain (DNS, certificate,
`HTTPRoute`), the code printed on the sticker, typing tolerance (lowercase, `I`
or `L` read as `1`), a rate limit on the short route, and the custom host of an
association (ADR 0007).

## Consequences

- The QR code of an equipment or of a unit holds about 30 characters instead of
  about 100, so it has fewer modules and reads better on a small or worn
  sticker.
- A short code can be guessed: anyone who tries codes finds public pages. These
  pages show the same data as the form, which is already public.
- The short host needs its own DNS record, certificate and `HTTPRoute` before
  production can set `SHORT_URL_HOST`.
- An equipment or a unit created by Foundry outside
  `EquipmentRepository::save()` skips the check. With 10^9 codes, a collision in the fixtures is very unlikely, and the
  unique index would report it.
