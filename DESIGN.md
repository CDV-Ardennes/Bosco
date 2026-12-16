---
name: Bosco
description: Equipment lifecycle for French associations, where every item wears its number like a race bib. Developed and distributed by CDV Voile Ardennes.
colors:
  ground: "#eef2f6"
  plate: "#fff"
  sunk: "#e2e8ef"
  ink: "#0b1f33"
  ink-soft: "#2f4560"
  muted: "#4f6278"
  line: "#d3dce6"
  on-ink: "#fff"
  cdv-navy: "#104273"
  cdv-navy-hover: "#1a5690"
  on-brand: "#fff"
  rail: "#104273"
  rail-text: "#e6eef6"
  rail-muted: "#a9c3dc"
  rail-hover: "#18548c"
  rail-line: "#2f6aa3"
  rail-current: "#fff"
  rail-current-text: "#104273"
  bosco-red: "#d7141c"
  bosco-red-tint: "#feeced"
  on-red: "#fff"
  red-on-rail: "#f25655"
  available-green: "#18804a"
  available-tint: "#e2f2e8"
  out-sail-purple: "#5b2a86"
  out-tint: "#efe7f7"
  warning-amber: "#8a5a00"
  warning-tint: "#fdf0d5"
typography:
  display:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "3rem"
    fontWeight: 800
    lineHeight: 1
    letterSpacing: "-0.03em"
  display-wide:
    fontFamily: "Archivo, system-ui, sans-serif"
    fontSize: "4.5rem"
    fontWeight: 800
    lineHeight: 1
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
    backgroundColor: "{colors.cdv-navy}"
    textColor: "{colors.on-brand}"
    rounded: "{rounded.control}"
    padding: "0.5rem 1.5rem"
    height: "2.75rem"
  button-primary-hover:
    backgroundColor: "{colors.cdv-navy-hover}"
  button-secondary:
    backgroundColor: "transparent"
    textColor: "{colors.cdv-navy}"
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
    backgroundColor: "{colors.cdv-navy}"
    textColor: "{colors.on-brand}"
  bib:
    backgroundColor: "{colors.plate}"
    textColor: "{colors.ink}"
    rounded: "{rounded.plate}"
    padding: "26px 16px 16px"
  bib-band:
    backgroundColor: "{colors.cdv-navy}"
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
    height: "2.75rem"
  rail-link-hover:
    backgroundColor: "{colors.rail-hover}"
  rail-link-current:
    backgroundColor: "{colors.rail-current}"
    textColor: "{colors.rail-current-text}"
  club-badge:
    backgroundColor: "#fff"
    textColor: "{colors.ink}"
    size: "2.5rem"
  user-button:
    textColor: "{colors.rail-text}"
    rounded: "{rounded.control}"
    padding: "0.25rem 0.75rem 0.25rem 0.25rem"
    height: "2.75rem"
  user-button-current:
    backgroundColor: "{colors.rail-current}"
    textColor: "{colors.rail-current-text}"
  user-menu:
    backgroundColor: "{colors.rail}"
    textColor: "{colors.rail-text}"
    rounded: "{rounded.plate}"
    padding: "0.25rem"
    width: "18rem"
  publisher-credit:
    backgroundColor: "{colors.rail}"
    textColor: "{colors.rail-muted}"
    rounded: "{rounded.control}"
    padding: "0 0.5rem"
    height: "2.75rem"
  login-panel:
    backgroundColor: "{colors.rail}"
    textColor: "{colors.rail-text}"
    typography: "{typography.display-wide}"
  count:
    backgroundColor: "{colors.bosco-red}"
    textColor: "{colors.on-red}"
    rounded: "{rounded.pill}"
    padding: "0 0.5rem"
  overdue-tag:
    backgroundColor: "{colors.warning-tint}"
    textColor: "{colors.warning-amber}"
    rounded: "{rounded.control}"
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
Colors: primary: cdv-navy #104273; primary: bosco-red #d7141c; secondary: available-green #18804a; secondary: out-sail-purple #5b2a86; neutral: ground #eef2f6; neutral: ink #0b1f33 (+24 more in the sidecar)
Fonts: Archivo (display, display-wide, headline, section-label, body, label, bib-title, band-word); Archivo Narrow (number-lg, number-md)
Type sizes: display 3rem, display-wide 4.5rem, headline clamp(1.75rem, 1.25rem + 1.5vw, 2.25rem), section-label 0.8125rem, body 1rem, label 0.875rem, number-lg 3.75rem, number-md 2.75rem, bib-title 1.25rem (+1 more in the frontmatter)
Spacing: 1 0.25rem, 2 0.5rem, 3 0.75rem, 4 1rem, 5 1.5rem, 6 2rem, 7 3rem, 8 4rem, band 10px, band-text 1.5rem, rail-width 15rem, rail-collapsed-width 4.5rem, topbar-height 3.5rem, target-min 2.75rem
Radius: control 4px, plate 6px, pill 999px
North Star: "The Race Bib"
Rules:
- The State Band Rule. A state colour (green, sail purple, red, ink) appears only as the state of a piece of equipment: the top band of a bib or the small band of a state tag. Navy is the brand and never a state.
- The One Red Rule. Red is Bosco's mark and the signal "look at this": to repair, missing, delete, error, late, a count to handle.
- The Navy Action Rule. The primary button, the current page of the pager, the focus ring, the text selection and the band of a bib without a state are CDV navy (`--color-brand`). Secondary buttons are outlined in navy.
- The Credit Rule. The CDV Voile Ardennes logo appears only in the "Proposé par" credit, in its light variant on navy: on the login page and at the foot of the expanded rail and of the phone drawer.
- The Tag Rule. The login tags (`login-tags.svg`) decorate the login page only. They are the only gradient of Bosco.
- The Narrow Number Rule. Numbers that identify or count equipment are set in Archivo Narrow 700 with tabular figures.
- The Pinned Plate Rule. A plate lifts only when the whole plate is a link and the pointer is on it.
- The Thumb Rule. The CSS is mobile-first from 320 px, with `min-width` queries at 40rem and 64rem only. Every control is a touch target of 44 × 44 px at least (`--target-min`), and a table of a list becomes cards on a phone (ADR 0025).
Don't:
- Don't use green, purple or red for decoration, links, charts or headings; they are equipment states.
- Don't use blue or navy as an equipment state; navy is the brand and carries the actions.
- Don't use red for a positive or primary action.
- Don't put #ED1C24 or the logo gradients in text, buttons or states; they live only in the logo and the login tags.
- Don't add a gradient outside the login tags, a second accent colour or a grey KPI tile.
- Don't add a label or eyebrow above the `h1`; the section label style belongs to `h2` only.
- Don't use icon fonts or glyph icons. The navigation and the icon buttons use the Lucide SVG icons of `assets/icons` (`ux_icon()`); the small marks (chevrons, pin holes) stay CSS borders.
- Don't show a club colour or theme: club identity is the logo only.
- Don't add a second theme control; light and dark follow the device setting unless the person chooses otherwise in the user menu.
- Don't add a second duration or easing curve.
- Don't add shadows other than `--shadow-plate` and `--shadow-lift`.
- Don't colour the printed band of a banded bib unless the word is an equipment state.
Components (34): Bib (signature), State tag, Overdue tag, Results, Buttons, Menu button, Pager, Danger zone, Inputs and forms, Navigation rail, User menu, Publisher credit, Login page, Club badge, Flash and count, Empty state, Primary Button, Secondary Button, Danger Button, Bib, Banded Bib Link, State Tag, Text Input, Choice Plate, Form Summary, Form Actions, Navigation Rail, Results List, Plain Results List, Danger Zone, Menu Button, Pager, Publisher Credit, Sticker sheet
Map: assets/fonts
Map: assets/images
Map: assets/app.js
Map: templates/form/theme.html.twig
Map: templates/layout/_publisher.html.twig
Map: templates/security/login.html.twig
Map: assets/styles/tokens.css
Map: translations/messages.fr.yaml
Map: templates/design/system.html.twig
Full: .impeccable/design-full.md (read a section when you need its detail)
