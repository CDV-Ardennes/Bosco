# 0032. PDF documents with Gotenberg

- Status: Accepted
- Date: 2026-12-16

## Context

Bosco has three documents for paper: the inventory book (issue #56), the
sticker sheet of the units (issue #36) and the QR code card of an equipment or
of a unit (issue #17). Each one was an HTML page of the application, which the
user printed with the print dialog of the browser. The result depended on the
browser and on its options:

- The browser added its headers and footers, unless the user unchecked an
  option. Each page showed a hint about it.
- Firefox and Chrome broke the pages differently. Issue #75 needed a lot of
  print CSS, and workarounds for Firefox, to get the same book in both.
- The stickers kept their size only at a scale of 100 %.

Issue #74 asks for PDF files made on the server: the same file for every user,
which the user opens, prints or sends.

## Decision

### Gotenberg and the bundle

- Gotenberg (`gotenberg/gotenberg`, a Docker service) converts HTML to PDF with
  Chromium. The application calls it through `sensiolabs/gotenberg-bundle`
  (1.4, which supports Symfony 8).
- The bundle uses the HTML mode: it renders the Twig template and sends the
  HTML, the stylesheets and the fonts in one request. Gotenberg never calls the
  application, so it needs no login and no route to the application.
- `config/packages/sensiolabs_gotenberg.yaml` holds the configuration:
  - the scoped HTTP client `gotenberg.client` on `GOTENBERG_DSN`;
  - A4 paper, the page size of the CSS (`prefer_css_page_size`), the
    backgrounds, and `fail_on_resource_loading_failed`, so that a missing font
    or stylesheet fails the PDF instead of making a wrong one;
  - the version of Gotenberg. Without it, the bundle asks Gotenberg its version
    on each new builder, and its profiler panel then makes every page fail when
    Gotenberg is down. The image tag in `compose.yaml` and in the Helm chart
    (`8.40`) and this version change together.

### The documents

- The routes don't change: `inventory_book`, `equipment_qr_code_print`,
  `equipment_unit_qr_code_print` and `equipment_unit_qr_codes_print`. They
  return the PDF with `Content-Disposition: inline`, so the browser shows it in
  its PDF viewer. The links open in a new tab.
- The file names say what the document is and when it was made:
  `livret-inventaire-<association>-<date>.pdf`,
  `etiquettes-<equipment>-<date>.pdf`, `qr-code-<equipment>.pdf` and
  `qr-code-<equipment>-<unit>.pdf`. The names of the equipment and of the units
  go through the `AsciiSlugger`.
- The templates (`inventory_book/pdf.html.twig`, `equipment/qr_code_pdf.html.twig`,
  `equipment/unit_qr_codes_pdf.html.twig`) are standalone HTML documents. They
  extend `pdf/base.html.twig`, not the layout of the application.
- `pdf/base.html.twig` sends the stylesheets of the application (`tokens.css`,
  `base.css`, `components.css`, `app.css`) and then `pdf.css`, with
  `gotenberg_asset()`. `pdf.css` holds the light theme and the rules of the
  paper: the `@page` rules and the page breaks of issue #75. The rules of the
  screen stay in `app.css`, so the documents and the design system share them.
- Gotenberg puts all the files in one folder, so the font URLs of `tokens.css`
  (`../fonts/…`) don't resolve. `pdf/base.html.twig` declares the fonts again,
  with URLs from `gotenberg_asset()`. These rules come last and replace the
  others.
- The QR codes are SVG data URIs from the Twig function `item_qr_code()`, with
  the logo of ADR 0018, because Gotenberg can't call `ShowEquipmentQrCode`.
- The book shows « Page X / Y » at the bottom of each page but the cover. A CSS
  margin box of the named page `inventory-book` makes it (`@bottom-center`,
  `counter(page)` and `counter(pages)`), and `@page inventory-book:first`
  removes it from the cover. The footer template of Gotenberg isn't used:
  Chromium draws it on every page, the cover too.

### Generation during the request

- The PDF is made during the request, and streamed to the browser. Nothing is
  stored. The book of the CVVFCM fixture takes about 3 seconds.
- The scoped client has `max_duration: 30`. When Gotenberg doesn't answer,
  answers with an error or takes more than 30 seconds, `PdfDocuments` logs the
  error and shows a page with « Le PDF n’a pas pu être généré. Réessayez dans
  quelques minutes. » and a 503 status. The bundle reads the status of
  Gotenberg before the response starts, so the error page can replace the PDF.
- The bundle throws its `ClientException`, or an exception of the HTTP client
  when the error happens before the conversion. `PdfDocuments` catches both.
  The upstream issue sensiolabs/GotenbergBundle#325 describes how the bundle
  throws a transport error twice. The tests check that the error page shows in
  both cases.

### Infrastructure

- `compose.yaml` adds the service `gotenberg`, with no published port: only
  `php` and `worker` reach it. `.env` sets `GOTENBERG_DSN=http://gotenberg:3000`.
- The Helm chart adds the Deployment and the Service `gotenberg`, internal to
  the cluster. The pod requests 512 MiB and is limited to 1 GiB, for Chromium.
  The ConfigMap sets `GOTENBERG_DSN` (ADR 0028).

### Tests

- The functional tests that check the real exchange use `#[UseRecord]` of
  `symfony/phpunit-bridge`: they replay an exchange with Gotenberg recorded in a
  HAR file next to the test. `SYMFONY_HTTP_RECORDER=record` records it again,
  with the service of `compose.yaml`. The recorder matches a request on its
  method and its URL: the bundle sends the body as a stream, which the recorder
  doesn't compare.
- The tests of the content use `FakeGotenberg`, which replaces the HTTP client
  of the bundle. It keeps the HTML and the file names of the request, and
  answers with a small PDF. The tests read the HTML as before.
- The end-to-end test `print.spec.ts` downloads the three PDF files made by the
  real Gotenberg, and checks the pages: the cover, the table of contents, the
  page numbers, the page breaks, 4 stickers per row, and one page for the card.

## Consequences

- The PDF is the same for every user and every browser. No browser header or
  footer, no print option to set. The hints about the print dialog are gone.
- The page breaks depend on Chromium only. The workarounds for Firefox that
  issue #75 needed on the layout of the application are gone.
- Every environment needs Gotenberg: dev, the end-to-end tests of the CI and
  production. The functional tests don't need it.
- Gotenberg uses memory on the cluster, about 512 MiB.
- Each PDF takes a few seconds. A document much larger than the book of the
  CVVFCM would need a generation in the background, which is out of scope.
- An upgrade of Gotenberg changes three places: the two image tags and the
  version in the configuration.
