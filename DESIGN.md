---
name: Bosco
description: Equipment lifecycle for French associations, where every item wears its number like a race bib.
colors:
  ground: "#f1f2ef"
  plate: "#fff"
  sunk: "#e6e8e3"
  ink: "#111311"
  ink-soft: "#3a3e3b"
  muted: "#5c615d"
  line: "#d9dbd5"
  on-ink: "#fff"
  rail: "#111311"
  rail-text: "#e8e9e6"
  rail-muted: "#a3a8a4"
  rail-hover: "#232623"
  rail-line: "#2e322e"
  rail-current: "#fff"
  rail-current-text: "#111311"
  bosco-red: "#d10027"
  bosco-red-tint: "#fde6ea"
  on-red: "#fff"
  available-green: "#18804a"
  available-tint: "#e2f2e8"
  out-blue: "#1f4fa3"
  out-tint: "#e4ebf7"
typography:
  display:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "3rem"
    fontWeight: 800
    letterSpacing: "-0.03em"
  headline:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "clamp(1.75rem, 1.25rem + 1.5vw, 2.25rem)"
    fontWeight: 800
    lineHeight: 1.15
    letterSpacing: "-0.02em"
  section-label:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 800
    lineHeight: 1.15
    letterSpacing: "0.1em"
  body:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
  number-lg:
    fontFamily: "Archivo Narrow, Archivo, system-ui, sans-serif"
    fontSize: "3.75rem"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "-0.02em"
    fontFeature: "tnum"
  number-md:
    fontFamily: "Archivo Narrow, Archivo, system-ui, sans-serif"
    fontSize: "2.75rem"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "-0.02em"
    fontFeature: "tnum"
  bib-title:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 700
    lineHeight: 1.2
  band-word:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 700
    letterSpacing: "0.08em"
rounded:
  control: "4px"
  plate: "6px"
  pill: "999px"
spacing:
  "1": "0.25rem"
  "2": "0.5rem"
  "3": "0.75rem"
  "4": "1rem"
  "5": "1.5rem"
  "6": "2rem"
  "7": "3rem"
  "8": "4rem"
  band: "10px"
  band-text: "1.5rem"
  rail-width: "15rem"
  rail-collapsed-width: "4.5rem"
  topbar-height: "3.5rem"
  target-min: "2.75rem"
components:
  button-primary:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.on-ink}"
    rounded: "{rounded.control}"
    padding: "0.5rem 1.5rem"
    height: "2.75rem"
  button-primary-hover:
    backgroundColor: "{colors.ink-soft}"
  button-secondary:
    backgroundColor: "transparent"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0.5rem 1.5rem"
    height: "2.75rem"
  button-secondary-hover:
    backgroundColor: "{colors.sunk}"
  button-danger:
    backgroundColor: "transparent"
    textColor: "{colors.bosco-red}"
    rounded: "{rounded.control}"
    padding: "0.5rem 1.5rem"
    height: "2.75rem"
  button-danger-hover:
    backgroundColor: "{colors.bosco-red}"
    textColor: "{colors.on-red}"
  menu:
    backgroundColor: "{colors.plate}"
    textColor: "{colors.ink}"
    rounded: "{rounded.plate}"
    padding: "0.25rem"
    width: "14rem"
  menu-item:
    backgroundColor: "transparent"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0.5rem 0.75rem"
    height: "2.75rem"
  menu-item-hover:
    backgroundColor: "{colors.sunk}"
  pager-item:
    backgroundColor: "transparent"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0 0.75rem"
    height: "2.75rem"
  pager-item-current:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.on-ink}"
  bib:
    backgroundColor: "{colors.plate}"
    textColor: "{colors.ink}"
    rounded: "{rounded.plate}"
    padding: "26px 16px 16px"
  bib-band:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.plate}"
    typography: "{typography.band-word}"
    height: "1.5rem"
    padding: "0 1rem"
  plate:
    backgroundColor: "{colors.plate}"
    rounded: "{rounded.plate}"
    padding: "1.5rem"
  form-plate:
    backgroundColor: "{colors.plate}"
    rounded: "{rounded.plate}"
    padding: "1.5rem"
    width: "40rem"
  input:
    backgroundColor: "{colors.plate}"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0.75rem"
    width: "32rem"
  rail-link:
    textColor: "{colors.rail-text}"
    rounded: "{rounded.control}"
    padding: "0.5rem 0.75rem"
    height: "2.5rem"
  rail-link-hover:
    backgroundColor: "{colors.rail-hover}"
  rail-link-current:
    backgroundColor: "{colors.rail-current}"
    textColor: "{colors.rail-current-text}"
  club-badge:
    backgroundColor: "#fff"
    textColor: "#111311"
    size: "2.5rem"
  count:
    backgroundColor: "{colors.bosco-red}"
    textColor: "{colors.on-red}"
    rounded: "{rounded.pill}"
    padding: "0 0.5rem"
  flash-success:
    backgroundColor: "{colors.available-tint}"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0.75rem 1rem"
  flash-error:
    backgroundColor: "{colors.bosco-red-tint}"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0.75rem 1rem"
---

# Design System: Bosco

<!-- impeccable:design-map -->
Name: Bosco
Colors: primary: ink #111311; secondary: available-green #18804a; neutral: ground #f1f2ef; primary: bosco-red #d10027; primary: bosco-red-tint #fde6ea; primary: on-red #fff (+16 more in the sidecar)
Fonts: Archivo (display, headline, section-label, body, label, bib-title, band-word); Archivo Narrow (number-lg, number-md)
Type sizes: display 3rem, headline clamp(1.75rem, 1.25rem + 1.5vw, 2.25rem), section-label 0.8125rem, body 1rem, label 0.875rem, number-lg 3.75rem, number-md 2.75rem, bib-title 1.25rem (+1 more in the frontmatter)
Spacing: 1 0.25rem, 2 0.5rem, 3 0.75rem, 4 1rem, 5 1.5rem, 6 2rem, 7 3rem, 8 4rem, band 10px, band-text 1.5rem, rail-width 15rem, rail-collapsed-width 4.5rem, topbar-height 3.5rem, target-min 2.75rem
Radius: control 4px, plate 6px, pill 999px
North Star: "The Race Bib"
Rules:
- The State Band Rule. A state colour (green, blue, red, ink) appears only as the state of a piece of equipment: the top band of a bib or the small band of a state tag.
- The One Red Rule. Red is Bosco's mark and the signal "look at this": to repair, delete, error, late, a count to handle.
- The Black Action Rule. The primary action is an ink button.
- The Narrow Number Rule. Numbers that identify or count equipment are set in Archivo Narrow 700 with tabular figures.
- The Pinned Plate Rule. A plate lifts only when the whole plate is a link and the pointer is on it.
- The Thumb Rule. The CSS is mobile-first from 320 px, with `min-width` queries at 40rem and 64rem only. Every control is a touch target of 44 × 44 px at least (`--target-min`), and a table of a list becomes cards on a phone (ADR 0025).
Don't:
- Don't use green, blue or red for decoration, links, charts or headings; they are equipment states.
- Don't use red for a positive or primary action.
- Don't add a second accent colour, a gradient card or a grey KPI tile.
- Don't add a label or eyebrow above the `h1`; the section label style belongs to `h2` only.
- Don't use icon fonts or glyph icons. The navigation and the icon buttons use the Lucide SVG icons of `assets/icons` (`ux_icon()`); the small marks (chevrons, pin holes) stay CSS borders.
- Don't show a club colour or theme: club identity is the logo only.
- Don't add a second theme control; light and dark follow the device setting unless the person chooses otherwise in the rail footer.
- Don't add a second duration or easing curve.
- Don't add shadows other than `--shadow-plate` and the `--shadow-lift` of a bib link.
- Don't colour the printed band of a banded bib unless the word is an equipment state.
Components (29): Bib (signature), State tag, Results, Buttons, Menu button, Pager, Danger zone, Inputs and forms, Navigation rail, Club badge, Flash and count, Empty state, Primary Button, Secondary Button, Danger Button, Bib, Banded Bib Link, State Tag, Text Input, Choice Plate, Form Summary, Form Actions, Navigation Rail, Results List, Plain Results List, Danger Zone, Menu Button, Pager, Sticker sheet
Map: assets/fonts
Map: assets/app.js
Map: templates/form/theme.html.twig
Map: assets/styles/tokens.css
Map: translations/messages.fr.yaml
Map: templates/design/system.html.twig
Full: .impeccable/design-full.md (read a section when you need its detail)
