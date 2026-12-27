# 0037. Usage guides

- Status: Accepted
- Date: 2026-12-27

## Context

Issue #86. A person who scans the QR code of a boat, a minibus or a compressor
often needs its usage guide: how to rig it, start it or store it. The guide was a
paper copy, or a PDF on somebody's computer.

The public page of the item (ADR 0029) is read on a phone, and Android Chrome
doesn't show a PDF inside a page. The assistant (ADR 0024) reads the data of
Bosco through the MCP tools (ADR 0021), and it can't read a PDF.

## Decision

### The guide of an equipment

- An equipment has no guide, or one PDF of 20 MB at most. A unit has no guide of
  its own: its page shows the guide of its equipment.
- `Equipment::$usageGuidePath` holds the path of the file:
  `{association}/{equipment}/{uuid}.pdf`. Each upload gets a new path. The use
  cases `AttachUsageGuide` and `RemoveUsageGuide` delete the replaced file after
  the database is saved. `DeleteEquipment`, `DeleteCategory` and the reset of the
  demo delete the directory.
- `UsageGuideVoter::MANAGE` lets the association admins attach, replace and
  remove a guide, except in the demo (ADR 0033): its visitors put no guide in the
  storage. The demo has a sample guide, on its minibus.
- `/{slug}/fiche/{id}/notice.pdf` serves the file to anyone, like the public page.
  An association must not put a secret in a guide.

### Storage

- The port `DocumentStorage` and its Flysystem storage `document.storage` are next
  to those of the photos (ADR 0014). They use the same S3 client and the same
  bucket, with the prefix of `S3_DOCUMENT_PREFIX` (`documents`).

### Viewer

- PDF.js (`pdfjs-dist`, Apache-2.0) draws one page at a time on a canvas, in the
  lazy Stimulus controller `pdf_viewer_controller.js`. The controller downloads
  the PDF when the viewer comes near the screen, because a guide can weigh 20 MB.
- The importmap has the `legacy` build of the module and of its worker. PDF.js
  supports Safari, from version 18, with this build only.
- PDF.js decodes the JBIG2, CCITT fax and JPEG 2000 images, common in scanned
  PDFs, with WebAssembly files that the importmap can't hold. `assets/pdfjs/` has
  a copy of `jbig2.wasm` and `openjpeg.wasm`, with their licences. PDF.js asks for
  them by name, and AssetMapper adds a digest to the names, so the controller
  gives PDF.js the URL of each file. The browser loads a decoder only when a PDF
  needs it.
- Bosco doesn't have the other optional files of PDF.js. A font that is not
  embedded in the PDF is replaced with a font of the device, and a text in
  Chinese, Japanese or Korean can be missing.

### Text of the guide

- `AttachUsageGuide` sends `ExtractUsageGuideText` to the worker, in the
  transaction that saves the guide. The handler extracts the text with
  `smalot/pdfparser` (LGPL-3.0, compatible with the AGPL of Bosco).
- The text is in its own table, `usage_guide_text`, not in a column of
  `equipment`. The lists, the valuation and the inventory book load whole
  equipment, and the audit log (ADR 0013) copies each column that changes. The
  audit log follows the path of the guide, not its text.
- A text belongs to the path of its guide. When a guide is replaced during the
  extraction, its text is never taken for the text of the new guide.
- An empty text means that the guide has no readable text: a scanned, encrypted
  or broken PDF. Bosco has no OCR.
- The parser runs in the memory of the worker (256 MB). It drops the images, and
  it refuses to decode a stream to more than 16 MB. Peak memory measured on
  2026-12-27, with `smalot/pdfparser` 2.15:

  | PDF                                             | Size    | Peak  |
  |-------------------------------------------------|---------|-------|
  | JPEG photos                                     | 19.1 MB | 22 MB |
  | Uncompressed images in Flate streams            | 18.7 MB | 22 MB |
  | 500 pages of text (3.6 million characters)      | 2.3 MB  | 19 MB |
  | One image that decodes to 400 MB                | 0.4 MB  | 3 MB  |

- A PDF can still exhaust the memory and kill the worker, and Messenger then
  delivers the message again. The handler saves the row of the text, with no
  content, before it starts the parser. The second delivery finds this row and
  stops.

### Assistant and MCP

- The read-only MCP tool `read_usage_guide` returns the text of the guide of an
  equipment to the members. It returns the first 50,000 characters, and says
  when the text is cut. It also says when there is no guide, no readable text, or
  no text yet.
- `get_equipment` returns `hasUsageGuide`.

## Consequences

- An update of `pdfjs-dist` must also copy the two WebAssembly files of the same
  version into `assets/pdfjs/`.
- The text of a guide goes to the provider of the model, and counts in the quota
  of the association. 50,000 characters are about 12,000 tokens, sent again at
  each turn of the conversation.
- When the worker dies during an extraction, the tool says that the text is not
  available. An admin uploads the guide again to start a new extraction.
- The end-to-end tests run on Chromium only (ADR 0023). A new version of PDF.js
  needs a manual check on an iPhone.
