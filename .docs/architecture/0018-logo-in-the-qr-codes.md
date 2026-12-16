# 0018. Logo in the QR codes

- Status: Accepted
- Date: 2026-12-14

## Context

Issue #16 asks for the Bosco logo at the centre of the QR codes of the public
defect report form (ADR 0017). A person who sees the sticker on an item then
knows which application the QR code opens.

A logo hides the modules under it. The decoder must rebuild these modules with
the error correction, and a printed sticker also wears out. ADR 0017 chose the
error correction level `medium` (15%) for the wear alone.

The QR codes were rendered and decoded with zxing-cpp, with random damage on
the modules outside the three finder patterns, 100 tries per value:

| Variant (equipment URL)    | 2% damaged | 4% damaged | 6% damaged |
|----------------------------|------------|------------|------------|
| `medium`, no logo (before) | 94         | 20         | 0          |
| `medium`, logo             | 28         | 0          | 0          |
| `quartile`, logo           | 99         | 77         | 9          |
| `high`, logo               | 100        | 96         | 56         |

`high` makes the code denser: the URL of a unit needs 65 modules per side,
against 57 with `quartile`, and a blurred 300 px rendering of it no longer
decodes.

## Decision

- This ADR replaces the error correction level of ADR 0017. The rest of
  ADR 0017 stays.
- The builder `svg` uses the error correction level `quartile` (25%).
- The builder `svg` puts `assets/images/qr-code-logo.svg` at the centre of the
  code, at 110 × 33 px on a code of 300 px. The SVG writer needs both sizes of
  an SVG logo, and it can't punch out the modules under the logo. The logo
  file carries its own white plate, which covers these modules.
- The logo is the wordmark "Bosco." of the application: Archivo at weight 800,
  letter spacing -0.03em, the colours `--color-ink` and `--color-red`. The
  letters are paths, not text, because an SVG embedded as an image can't load
  a font. The ratio of the file is 10:3, the ratio of the configured sizes.

## Consequences

- The QR codes with the logo resist wear better than the QR codes without a
  logo did with `medium`.
- The codes have more modules per side (49 instead of 41 for an equipment, 57
  instead of 49 for a unit), so each module is smaller at the same printed
  size.
- A change of the brand needs a new `qr-code-logo.svg`. Change the width and
  the height in `config/packages/endroid_qr_code.yaml` if its ratio changes.
- The logo is embedded in each SVG as a base64 data URI, about 5.6 KB.
- The PDF documents (ADR 0032) embed each SVG, with its logo, as a data URI:
  Gotenberg can't call the route of the QR code.
