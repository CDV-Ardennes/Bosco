# 0017. Public defect reporting

- Status: Accepted
- Date: 2026-12-14
- Amended: 2026-12-15 (the QR codes open the public page of the item, issue #66,
  ADR 0029)
- Amended: 2026-12-16 (the sticker sheet is one grid, issue #75)

## Context

Issue #14 asks that anyone can report a defect on a piece of equipment, or on a
unit of a pooled equipment: members, volunteers, and visitors without an
account. The visitor scans a QR code stuck on the item, or opens a link. The
members of the association then review the reports in the back-office, and can
put the item out of service when they acknowledge a report.

Until now, every page needs a logged-in user (ADR 0011). A public form can
receive spam, and the photos it accepts use storage. The visitor must not see
the data of the association. ADR 0004 says that an aggregate never changes
another aggregate.

## Decision

### The DefectReport aggregate

- `DefectReport` is an aggregate root, in the table `defect_report`. It
  references its association, its equipment and, for a pooled equipment, an
  optional unit. All three have `ON DELETE CASCADE`: removing a unit deletes
  its reports, like its inventory sheets (ADR 0014).
- A report has a title, a description, an optional photo, and the identity of
  the reporter: first name, last name, email and an optional phone number. The
  `Reporter` value object carries the identity, and the aggregate stores it in
  columns, like `EquipmentDetails` (ADR 0012).
- Its status (`DefectReportStatus`) is `pending`, then `acknowledged` or
  `ignored`. Both are final. The member who processed the report and the time
  are recorded (`processed_by_id` with `ON DELETE SET NULL`).
- `DefectReport::submit()` refuses a decommissioned unit, and a decommissioned
  equipment of the `Quantity` or `Individual` mode. A pooled equipment has no
  state of its own: a report without a unit is always accepted.
- `DefectReport` is followed by the audit log (ADR 0013). A public submission
  has no logged-in user, so its entry has no actor.

### Public pages

- The form is at `/{slug}/signaler/{id}`, and `/{slug}/signaler/{id}/{unitId}`
  for a unit. The public page of the item (ADR 0029) links to it, and the QR
  codes printed before ADR 0029 open it. The routes use the existing ids, and
  resolve the association from the slug (ADR 0007). `access_control` gives
  `PUBLIC_ACCESS` to `^/[^/]+/signaler/`. These controllers have no
  `#[IsGranted]`, unlike the rule of ADR 0011.
- The pages show the name of the association, the name of the equipment, the
  label of the unit and, for a pooled equipment without a unit in the URL, an
  optional list of the units that are not decommissioned. Nothing else: no
  submitted report and no photo is public.
- The form uses the default CSRF token of Symfony forms, which is stored in the
  session. Opening the form starts a session for the visitor.
- The limiter `defect_report` of `symfony/rate-limiter` protects the
  submission: a sliding window of 5 submissions per 15 minutes, for each IP
  address. It counts every POST, valid or not. Over the limit, the page answers
  429 with a message. Opening the form is not limited.

### Photos

- The photos use the port `PhotoStorage` and the storage `photo.storage` of
  ADR 0014, with the same accepted types and size. The path is
  `{association}/{equipment}[/{unit}]/defect-reports/{report}.{extension}`, in
  the directory of the equipment or of the unit, so the existing deletions of
  these directories delete the photos too.
- `ShowDefectReportPhoto` serves a photo to the members of the association
  only, with `#[IsGranted(AssociationVoter::MEMBER)]`, like
  `ShowInventorySheetPhoto`.

### QR codes

- `endroid/qr-code-bundle` generates the QR codes. The builder `svg` writes
  SVG, with the error correction level `medium`, because a printed sticker
  wears out. The route of the bundle is disabled: it renders any text as a QR
  code.
- `ShowEquipmentQrCode` returns the SVG of a QR code, for an equipment or a
  unit, to the members only. Since ADR 0029, the QR code holds the short URL of
  the equipment or of the unit, which redirects to its public page, instead of
  the URL of the form. Nothing is stored. The equipment page shows the QR code of the
  equipment, and each unit that is not decommissioned has a link to its own QR
  code.
- The sticker sheet prints a 40 × 40 mm sticker for each unit that is not
  decommissioned. The stickers flow in one grid, and the browser makes the
  pages: 28 stickers on an A4 page at a scale of 100 %, and fewer per row at a
  higher scale. The page has no margin, so that the browser prints no headers
  and footers.

### Triage

- The list of the reports shows the `pending` reports by default. The query
  parameter `statut` selects another status. The page reads the repository
  directly (ADR 0009).
- `IgnoreDefectReport` ignores a report and doesn't change the equipment.
- `AcknowledgeDefectReport` acknowledges a report. When the member asks, it
  first puts the item out of service with `Equipment::changeStateTo()` or
  `changeUnitStateTo()`, and saves the equipment and the report in one
  transaction (`TransactionRunner`, ADR 0014).
- The option exists for an `Individual` equipment and for a report on a unit,
  when a transition leads from the current state to `out_of_service`. A
  `Quantity` equipment has one state for all its items, so a report on one item
  never puts the whole quantity out of service. A pooled report without a unit
  has no state to change.

## Consequences

- A visitor can send a report without an account. The association reads the
  contact of the reporter in the report, and contacts them outside Bosco.
- Many visitors behind one IP address, such as the Wi-Fi of a club, share the
  limit of 5 submissions per 15 minutes.
- The id of an equipment is in the printed URL. A printed QR code can't be
  revoked: it stops working when the item is decommissioned or deleted.
- The custom host of an association is still not resolved (ADR 0007). The QR
  code holds the URL with the slug, on the host of the request that generated
  it.
- `endroid/qr-code-bundle` 7.1 needs PHP 8.5. The Docker image and the CI use
  PHP 8.5, but `composer.json` still allows PHP 8.4.
- A failure between the database commit and the deletion of a photo leaves a
  file without a row, as in ADR 0014.
