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

<!-- Recorded from the build (assets/styles/tokens.css, base.css, shell.css, components.css, app.css, templates/security/login.html.twig, templates/layout/_publisher.html.twig, assets/images). The tokens in assets/styles/tokens.css are the source; this file explains them. The style guide at /_design (dev and test only) shows every component. -->

## Overview

**Creative North Star: "The Race Bib"**

Every piece of equipment wears its number like a race bib or a sail number: big, dark, unmissable, with a coloured band on top that says its state. The bib is the one of a CDV Voile Ardennes regatta. A flat navy rail runs on the left, the ground is a cool blue-grey, and white plates are pinned on it. The number or the name on the plate is the first thing a volunteer reads, and the band colour is the second.

Bosco is developed and distributed by CDV Voile Ardennes, so the whole world uses the colours of the committee: the navy of its logo carries the rail and every action, and the red sail of its logo is Bosco's mark, the full stop of "Bosco.". The logo itself appears in the credit "Proposé par CDV Voile Ardennes" only, and the gradients of its sails only on the login tags.

The system refuses the category default of a SaaS admin: grey KPI tiles, a decorative blue accent, gradient cards and icon-led navigation. Colour is not decoration. A colour on a plate is a state. Navy is for actions, and red is for Bosco's mark and for what needs attention.

Light and dark follow the device setting (`prefers-color-scheme`) by default, through `light-dark()` in every colour token. The theme selector of the user menu lets a person force light or dark; the browser keeps the choice. In dark mode the ground and plates become deep navy greys, ink becomes off-white, the navy of the actions becomes a light sky blue (#8cc4ec), and the rail becomes a deeper navy (#0a2a4a), set off from the page by a 1px rail line.

**Key Characteristics:**
- White bib plates with two pin holes and a 10px top band that carries the state; the number is the focal element.
- Archivo for text, Archivo Narrow for numbers only.
- CDV navy for the rail and every action, red for Bosco's mark and for what needs attention.
- The CDV Voile Ardennes logo only in the credit, and the gradients of its sails only on the login tags.
- One motion duration and one easing.
- Flat, with one soft plate shadow; the login tags are the only gradient.

## Colors

The navy and red of CDV Voile Ardennes on a cool blue-grey ground, with four state colours that appear only as a state.

### Primary
- **CDV Navy** (#104273, dark #8cc4ec, `--color-brand`): the primary button, the outline and text of a secondary button, the current page of the pager, the focus ring, the text selection, the table header rule, a checked choice plate, checkboxes, the user's chat message, and the band of a bib without a state. Hover: #1a5690 (dark #b3d9f4, `--color-brand-hover`).
- **On Brand** (#fff, dark #0b1f33, `--color-on-brand`): text on a navy fill. In dark mode the fill is light, so the text turns ink.
- **Bosco Red** (#d7141c, dark #ff6b72, `--color-red`): the red sail of the logo, darkened so that red text keeps 4.5:1 on the ground, the plates and the red tint. It is the full stop of the "Bosco." mark on a light ground, the "to repair" and "missing" states, destructive actions, form errors, late values and count badges. Tint: #feeced (dark #3a1d22).
- **Red on Rail** (#f25655, dark #ff6b72, `--color-red-on-rail`): the lighter red sail of the logo. It is the full stop of the mark on navy (top bar, rail, login panel), where it keeps 3:1.
- **On Red** (#fff, dark #0b1f33): text on a red fill (danger button hover, count badge). In dark mode the text turns ink, because white on the lighter dark red does not reach 4.5:1.

### Secondary (equipment states)
- **Available Green** (#18804a, dark #46c47f): the band of an available item; with its tint (#e2f2e8, dark #193225), the success flash.
- **Out Sail Purple** (#5b2a86, dark #b997e8): the band of an item that is out or booked. It is the purple where the two sails of the logo overlap. Tint: #efe7f7 (dark #2a1f3a).
- **To repair** is Bosco Red, and **out of service** is Ink: `--color-repair` and `--color-retired` are aliases, not new hues.
- **Warning Amber** (#8a5a00, dark #f0b44c, tint #fdf0d5, dark #3a2c12): an overdue maintenance operation only (ADR 0026). The word says it, the colour only repeats it. It is not a band colour.

### Neutral
- **Blue-grey Ground** (#eef2f6, dark #0d1a26): the page background, the cool grey of the CDV Voile Ardennes documents.
- **Plate White** (#fff, dark #16263a): bibs, plates, tables, inputs.
- **Sunk** (#e2e8ef, dark #122131): table headers, row hover, secondary button hover.
- **Navy Ink** (#0b1f33, dark #eef3f8): text, headings, and the "out of service" state.
- **Ink Soft** (#2f4560, dark #c9d5e2): input borders, choice plate hover.
- **Muted** (#4f6278, dark #9fb2c6): secondary text, labels of definition lists, table headers.
- **Line** (#d3dce6, dark #263a4f): hairline rules, pin hole rims, dashed empty plates.
- **Rail** (#104273, dark #0a2a4a): the flat navy of the rail, the phone top bar, the login panel and the credit strip. Its text is #e6eef6, its muted text #a9c3dc, its hover #18548c (dark #123a62) and its line #2f6aa3 (dark #1d4a75). The current link is a white plate with navy text (#104273).

### CDV Voile Ardennes identity
- **Logo:** `cdv-voile-ardennes.svg` (colours, on white) and `cdv-voile-ardennes-light.svg` (white lettering, for navy). Bosco shows only the light variant, in the credit. The colour variant appears only in the style guide.
- **Tags:** `login-tags.svg` draws two tilted equipment tags with a punched hole, in the gradients of the logo: the radial blue of its sails on the big tag, the red sail from #F25655 through #ED1C24 to #910F14 on the small tag, and purple where the tags overlap. The tags stand for the inventory, so the motif fits every association, not only sailing clubs.
- **Icons:** the favicon, the Apple touch icon and the PWA icons are a navy square (#104273) with the white B of Archivo and a light red dot (#f25655). The QR code logo is the ink B with the red dot on white. The manifest theme colour is #104273 and its background colour #eef2f6. The `theme-color` meta is #104273 in light and #0a2a4a in dark.

### Named Rules
**The State Band Rule.** A state colour (green, sail purple, red, ink) appears only as the state of a piece of equipment: the top band of a bib or the small band of a state tag. Navy is the brand and never a state. A plate with no state keeps a navy band, and so does a banded bib that prints a word that is not a state.

**The One Red Rule.** Red is Bosco's mark and the signal "look at this": to repair, missing, delete, error, late, a count to handle. It is never used for decoration or for a positive action.

**The Navy Action Rule.** The primary button, the current page of the pager, the focus ring, the text selection and the band of a bib without a state are CDV navy (`--color-brand`). There is at most one primary action per page header; other actions are secondary buttons, outlined in navy.

**The Credit Rule.** The CDV Voile Ardennes logo appears only in the "Proposé par" credit (`templates/layout/_publisher.html.twig`), in its light variant on navy: on the login page, and at the foot of the expanded rail and of the phone drawer. The collapsed rail hides it.

**The Tag Rule.** The login tags (`login-tags.svg`) decorate the login page only, and they are the only gradient of Bosco. #ED1C24 and the logo gradients live only in the logo and this motif, never in text, buttons or states. The hard-stop `linear-gradient()` fills of the bib band, the state tag and the rail column are flat colour, not gradients.

## Typography

**Text Font:** Archivo (variable, 400 to 800), with system-ui and sans-serif as fallback. A grotesque with enough weight at 800 for headings, plain at 400 for reading.

**Number Font:** Archivo Narrow (variable, 600 to 700), with Archivo as fallback. The condensed cut of the race number: bib numbers, ranks and values in results, club initials. Both fonts are self-hosted woff2 in `assets/fonts`, one file per subset (latin, latin-ext).

### Hierarchy
- **Display** (800, 3rem, line-height 1, -0.03em; 4.5rem from 64rem): the white "Bosco." mark on the navy panel of the login page only.
- **Rail mark** (800, 1.75rem, -0.02em, white): the "Bosco." mark of the top bar and the rail.
- **Headline** (800, clamp from 1.75rem to 2.25rem, line-height 1.15, -0.02em, `text-wrap: pretty`): the `h1` of each page, usually the association or record name.
- **Section label** (800, 0.8125rem, 0.1em tracking, uppercase): the `h2` that names a section of the page. It is a real heading, never a decoration above the `h1`.
- **Body** (400, 1rem, line-height 1.5): all running text.
- **Label** (600, 0.875rem): form labels, small meta, the rail club name.
- **Number large / medium** (Archivo Narrow 700, 3.75rem / 2.75rem, line-height 1, -0.02em, tabular figures): the number on a bib, its focal element. Large with `bib--large`.
- **Bib title** (Archivo 700, 1.25rem, line-height 1.2): the name under the number on a bib.
- **Band word** (Archivo 700, 0.8125rem, 0.08em tracking, uppercase, plate colour): a word printed in the band of a banded bib, like the event name on a race bib.

Text sizes come from the scale `--text-xs` 0.8125rem, `--text-sm` 0.875rem, `--text-md` 1rem, `--text-lg` 1.25rem, `--text-xl` 1.75rem, `--text-2xl` 2.25rem. Tables use tabular figures.

### Named Rules
**The Narrow Number Rule.** Numbers that identify or count equipment are set in Archivo Narrow 700 with tabular figures. Running text never uses Archivo Narrow.

## Layout

The CSS is mobile-first (ADR 0025). The base rules target a phone of 320 px. Two `min-width` queries add the larger screens: 40rem (a wide phone or a tablet) and 64rem (a desktop).

- **Phone:** a sticky navy top bar (3.5rem plus the safe area) holds the mark and a square menu button. The navigation is a drawer from the left edge (`min(20rem, 100vw - 2.75rem)`) over a backdrop, with `--shadow-lift` when open. Without JavaScript, the navigation stays in the flow of the page, under the top bar. The page has 1.5rem top padding, 1rem side padding, and a bottom padding that keeps the last action above the chat launcher.
- **From 40rem:** the page padding becomes 2rem, and the sections are 2rem apart. The page header puts its actions next to the title, tables show as tables, definition lists become two columns, and plates get 1.5rem padding.
- **From 64rem:** a two-column grid, a 15rem navy rail and the page (`minmax(0, 1fr)`). The top bar is hidden. The rail is sticky and full height, with a 1px rail-line border on its inline end; its colour runs down the whole page. The navigation scrolls inside the rail with a thin scrollbar in the rail line colour. The page content has a maximum width of 80rem and padding of 2rem 3rem 4rem.
- **Collapsed rail:** from 64rem, the rail collapses into a 4.5rem icon rail (`data-rail="collapsed"`). It hides the mark and the credit, shows the user button as its initials, and shows each link label and the name of the user as a tooltip on hover and focus.
- **Page header:** title and context on the left, actions on the right, aligned to the bottom; one column below 40rem.
- **Bib grid:** two columns with a 0.75rem gap on a phone; `repeat(auto-fill, minmax(12rem, 1fr))` with a 1rem gap from 40rem.
- **Spacing:** one scale in 4px steps (0.25, 0.5, 0.75, 1, 1.5, 2, 3, 4rem). Sections inside a page are 1.5rem to 3rem apart; items inside a section are 0.75rem to 1rem apart.
- **Forms:** one field per row, inputs at most 32rem wide, 1.5rem between fields. A form on a plate is at most 40rem wide.

### Named Rules
**The Thumb Rule.** The CSS is mobile-first from 320 px, with `min-width` queries at 40rem and 64rem only. Every control is a touch target of 44 × 44 px at least (`--target-min`), and a table of a list becomes cards on a phone (ADR 0025).

## Elevation & Depth

Flat. Plates sit on the ground with one soft navy-tinted shadow, the way a bib lies on a jersey. There is no layering beyond that.

**Shadow Vocabulary:**
- `--shadow-plate` (`0 1px 2px rgb(11 31 51 / 0.12)`, dark `0 1px 2px rgb(0 0 0 / 0.5)`): every plate, bib, table, results list and menu.
- `--shadow-lift` (`0 6px 14px rgb(11 31 51 / 0.14)`, dark `0 6px 14px rgb(0 0 0 / 0.55)`): the hover of a bib that is a link, with `translateY(-2px)`, and the open phone drawer. With reduced motion the shadow stays and the movement goes.
- Focus on inputs (`0 0 0 2px plate, 0 0 0 4px navy`): a ring, not an elevation.

### Named Rules
**The Pinned Plate Rule.** A plate lifts only when the whole plate is a link and the pointer is on it. Nothing else floats.

## Shapes

- **Plates and bibs:** gently rounded (6px, `--radius-plate`). The printed band of a banded bib is 1.5rem high (`--band-text`) and keeps the top corners of the plate.
- **Controls** (buttons, inputs, rail links, flashes, the credit): 4px (`--radius-control`).
- **Pills and circles:** the count badge (999px) and the club badge (50%).
- **Pin holes:** two 0.45rem circles in the ground colour with a 1px line rim, 0.5rem from each side, just under the band. They show the ground through the plate.
- **Borders:** 1px line for rules, 2px navy for button outlines and the table header rule, 2px dashed line for empty states.
- **Chevrons:** drawn with two 2px borders and a rotation (back link, menu button). No icon font, no glyphs.
- **Icons:** the Lucide SVG icons of `assets/icons`, through `ux_icon()`, in the navigation and the icon buttons.

## Components

### Bib (signature)
The race bib: the unit that shows a piece of equipment, a category or a count.
- **Shape:** a plate (6px radius, plate shadow) with a 10px band on top, painted as a background so it follows the radius. Padding 26px (band plus 1rem) on top, 1rem on the sides and bottom. Two pin holes under the band.
- **Content:** the number is the focal element. `bib__number` (Archivo Narrow 700, 2.75rem, or 3.75rem with `bib--large`), then `bib__title` (Archivo 700, 1.25rem), `bib__label` (700) and `bib__meta` (0.875rem, muted).
- **Banded:** `bib--banded` replaces the 10px band with a 1.5rem `bib__band` that prints one word in uppercase plate-coloured text. The band stays navy when the word is not an equipment state. The pin holes move under the wider band.
- **States:** `bib--available` (green band), `bib--out` (sail purple), `bib--repair` (red), `bib--retired` (ink). Without a modifier the band is navy.
- **Link:** when a bib contains a link, the whole plate is the target (the link's `::after` covers it). Hover lifts the plate by 2px with `--shadow-lift`; focus draws a 2px navy outline around the plate. With `prefers-reduced-motion: reduce` the plate does not move.
- **Empty:** `bib--empty` has no band, no pin holes and no shadow, and a 2px dashed line border. It invites to add the first item.
- The login form is a bib too: the navy band sits on top of the form plate.

### State tag
The band of a bib at text size, for tables and lists: a 1.1rem by 0.8rem swatch whose top 40% is the state colour, followed by the state name (600). The "to repair" and "missing" tags also colour their text red.

### Overdue tag
A planned maintenance operation whose date is before today (ADR 0026): a small amber box (1px amber border, amber tint, amber text, 700, 0.8125rem, 4px radius). An overdue value in a results list or a maintenance table is amber and 700.

### Results
A list ranked like a race result, on a plate. Each row has the rank (Archivo Narrow 700, 1.25rem, muted), the name (600) with an optional muted detail, and a value (Archivo Narrow 700, tabular). `results__value--late` turns the value red. Rows are separated by 1px lines. `results--plain` drops the rank column: the rows are facts (counts, totals), not a ranking. A name in a results row can be a link, underlined on hover only.

### Buttons
- **Primary** (`.button`, and a `<button type="submit">` without a class in a form): navy background, on-brand text, 700, 2px navy border, 4px radius, at least 2.75rem by 2.75rem. Hover: navy hover.
- **Secondary** (`.button--secondary`): transparent, navy text, 2px navy border. Hover: sunk background.
- **Danger** (`.button--danger`): transparent, red text, 2px red border. Hover: red background, on-red text.
- **File input:** the file selector button is a secondary button, outlined in navy.
- **Disabled:** 45% opacity, `not-allowed` cursor.
- `.actions` groups buttons with a 0.75rem gap.

### Menu button
A list of more than 2 actions on one subject (a row of a table, the state of an equipment) opens from one secondary button, so that the row stays short. A list of 1 or 2 actions keeps its buttons. The partial is `templates/_action_menu.html.twig`.
- **Button:** a secondary button with a chevron drawn with CSS borders, pointing down. In a unit row, its accessible name includes the unit ("Actions : unité M1").
- **Menu:** an HTML popover. The browser opens it, and closes it on Escape or on a click outside, without JavaScript. CSS anchor positioning places it 0.25rem under the button, and flips it above or to the left when the screen is too small. A plate (6px radius, 1px line, `--shadow-plate`), 0.25rem padding, at least 14rem wide.
- **Items:** the full width of the menu, at least 2.75rem high, label typography (600, 0.875rem), left aligned, 4px radius. Hover: sunk background. A destructive item (`menu__item--danger`) has red text, and a red background with on-red text on hover. It comes last in its group.
- **Groups:** when the menu holds two kinds of actions, each group starts with a muted section label. A 1px line separates the groups.
- **Motion:** the menu fades in and moves down by 0.25rem, with the one duration and easing curve.

### Pager
The page links under a long list (`templates/_pager.html.twig`, ADR 0019). It shows only when the list has more than one page.
- **Items:** at least 2.75rem by 2.75rem, 700, tabular figures, 4px radius, a 2px line border. Hover: sunk background and navy border.
- **Current page:** a navy plate with on-brand text (`pager__item--current`, `aria-current="page"`).
- **Steps:** « Précédent » and « Suivant » have 1rem side padding. The first page has no « Précédent », the last page no « Suivant ».
- **Gap:** a muted ellipsis between distant pages, hidden from screen readers.
- The page numbers are not equipment numbers: they stay in Archivo, not Archivo Narrow.

### Danger zone
A destructive action stands alone at the end of the page: 3rem below the content, above a 1px line, with a short muted explanation on the left and the danger button on the right.

### Inputs and forms
Every Symfony form goes through the theme `templates/form/theme.html.twig`. A field is its label, its help, its widget, then its errors, 0.5rem apart, with 1.5rem between fields.
- Inputs: 1px ink-soft border, 4px radius, plate background, at least 2.75rem high, as wide as their field. Focus replaces the outline with a 2px plate gap and a 2px navy ring. A wrong input gets a red border. Checkboxes use the navy accent colour.
- Labels are 600 at 0.875rem. An optional field adds a muted "(facultatif)" in its label; a required field has no mark. Help text is muted at 0.875rem, between the label and the input.
- Errors are a red list at 0.875rem, 600, under the input. When two fields or more are wrong, or the form itself has an error, a summary opens the form: a red-tint box with a 2px red border, a title that counts the errors, and a link to each wrong field.
- Expanded choices are a fieldset of choice plates: 3rem high, 2px line border, ink-soft border on hover, navy border and navy focus outline when chosen, dashed when the field is locked. A choice of equipment state shows its state tag.
- A long form is split in titled sections (`.form-section`, an `h2` section label, a 1px line between sections). Two short fields sit side by side in a `.field-group`, and stack on a phone.
- A form ends with `.form-actions` above a 1px line: the primary button, then a muted "Annuler" link. On a phone, the buttons take the full width.

### Navigation rail
Flat navy. From top to bottom: the header with the "Bosco." mark (800, 1.75rem, white, red-on-rail full stop) and the collapse button, the club block, the grouped navigation, and the footer with the user button and the credit. The spacing is tight (0.5rem between the parts, 0.75rem padding), so that every link of an admin fits on a 1366 × 650 page.
- **Links:** at least 2.75rem high, 600, 4px radius, a Lucide icon before the label. Hover: rail hover. Current page (`aria-current="page"`): a white plate with navy text.
- **Groups:** a title over its links, always open. The title is an `h2` in the section label style in rail muted, 1.5rem above the group, and its list carries `aria-labelledby`.
- **Focus:** a white outline inside the rail and the top bar.
- **Square buttons** (menu, close, collapse): 2.75rem, 1px rail-line border, white icon, rail hover.
- **Club block:** the club badge and the name on 2 lines at most, cut with an ellipsis. The full name is the `title` of the block.
- **User button:** at least 2.75rem high, like a link: a white circle (2.25rem) with the initials of the user in Archivo Narrow 700 and navy ink, the name, and a CSS chevron that points up. Hover and open menu: rail hover. On the pages of the menu (access tokens): a white plate with navy text, and the circle turns navy. On the collapsed rail, the circle only.
- **User menu:** a menu in the colours of the rail (rail background, 1px rail line, `--shadow-lift`, at most 18rem wide), above the user button. It holds the email (white, 600) and the association or "Super administrateur" (rail muted, 0.8125rem), the access tokens, the theme selector and the logout. Its items take the rail hover, and the current item is a white plate with navy text.
- **Theme selector:** "Auto", "Clair" and "Sombre" in one segmented bar of radio buttons (1px rail line, 4px radius at the ends). The chosen segment is a white plate with navy text, like the current link. The selector shows only when JavaScript runs.
- **Scrollbar:** from 64rem the navigation scrolls inside the rail, with a thin scrollbar in the rail line colour.

### Publisher credit
"Proposé par" and the light CDV Voile Ardennes logo (6rem wide), as one link to the CDV Voile Ardennes site (`templates/layout/_publisher.html.twig`). The label is rail muted at 0.8125rem. The link is at least 2.75rem high with 0.5rem side padding and a 4px radius. It sits only on navy: the foot of the rail and the phone drawer, and the login page. The collapsed rail hides it.

### Login page
The cover of a CDV Voile Ardennes document.
- **Phone:** a navy band at the top (at least 12rem high), with the tags bleeding off its right edge, the white "Bosco." mark (3rem) with its red-on-rail full stop, and the tagline in rail text. The login bib sits on the ground under it (at most 26rem wide), and the credit closes the page in a navy strip.
- **From 64rem:** the navy panel takes the left three fifths of the screen (`3fr` against `2fr`) and its full height. The tags bleed off its left edge. The mark (4.5rem), the tagline and, at the bottom, the credit sit in the right part of the panel (from 54% of its width). The login bib is centred on the ground to the right, with its navy band and its navy primary button.
- The focus outline is white on the navy credit strip.

### Club badge
Club identity is a logo only. Until associations can upload a logo, a white circle (2.5rem) shows up to three initials of the association name in Archivo Narrow 700 and navy ink, skipping short French words ("de", "des", "la"...). It sits in a block with a 1px rail-line border, next to the club name in white.

### Page header and back link
The page header holds the `h1`, an optional muted context line, and the actions. The back link (0.875rem, 600, muted, ink on hover) is a drawn left chevron and a label, placed above the header.

### Plate, table and definition list
`.plate` puts content that is not a bib (a form, a definition list) on a plate, with 1rem padding on a phone and 1.5rem from 40rem. A form on a plate is at most 40rem wide. From 40rem, tables are plates: a sunk header row with a 2px navy rule, 1px line between rows, sunk hover. On a phone, each row of a table is a card. Definition lists are a two-column grid of muted labels and values from 40rem.

### Flash and count
Flashes are 4px-radius boxes with a 1px border: green border and green tint for success, red border and red tint for errors, ink text in both. The count badge is a red pill with on-red 700 text at 0.8125rem, on a navigation link or after a section title. It counts what waits for an action.

### Empty state
`.empty`: a 2px dashed line border on a 6px radius, muted centred text, 2rem by 1.5rem padding.

### Sticker sheet
`.sticker-sheet__page` prints the QR codes of the units of an equipment as 40 × 40 mm `.sticker` cells, 4 columns, on white paper with navy ink text (#0b1f33) in both themes. A sticker holds the QR code (27 mm, smaller when the label wraps) and the unit label under it, in Archivo Narrow 700 at 9pt with tabular figures. Thin dashed lines (0.2 mm, muted #4f6278) are the cut marks. On paper, the named page `sticker-sheet` (A4) holds 28 stickers, and the template starts a new page every 28 units.

## Do's and Don'ts

### Do:
- **Do** show a piece of equipment as a bib, with its number in Archivo Narrow and its state as the band colour (`bib--available`, `bib--out`, `bib--repair`, `bib--retired`).
- **Do** keep the band navy (`--color-brand`) when the bib has no state.
- **Do** use the navy button (`.button`) for the one primary action of a page, and `.button--secondary`, outlined in navy, for the others.
- **Do** put a destructive action alone in a `.danger-zone`, as a `.button--danger` outlined in red.
- **Do** group a list of more than 2 actions in a menu button, and keep a list of 1 or 2 actions as buttons.
- **Do** set the full stop of the "Bosco." mark in `--color-red-on-rail` on navy, and in `--color-red` on a light ground.
- **Do** show the CDV Voile Ardennes logo only through `templates/layout/_publisher.html.twig`, on navy.
- **Do** animate with `var(--duration)` (160ms) and `var(--ease)` (`cubic-bezier(0.16, 1, 0.3, 1)`), and only `background-color`, `border-color`, `color`, `box-shadow`, `opacity`, `transform` and `translate`. Under `prefers-reduced-motion: reduce`, transitions are cut and nothing moves.
- **Do** put text on a red fill in `var(--color-on-red)` and text on a navy fill in `var(--color-on-brand)`, never a fixed white.
- **Do** make the number the focal element of a bib; the title sits under it in Archivo.
- **Do** take every colour, size and space from the tokens in `assets/styles/tokens.css`, so that dark mode follows. Where a custom property can't reach (the email, the offline page, the manifest, the `theme-color` meta, the icons), copy the token value.
- **Do** show the club with its logo, or with the white initials badge until logos exist.
- **Do** write interface text in French through `translations/messages.fr.yaml`. The style guide (`templates/design/system.html.twig`) is the exception: it documents the system for the team.
- **Do** follow the writing rules of AGENTS.md (section Writing) in this file, in comments and in docs: plain, factual English, one idea per sentence, and no em-dashes.

### Don't:
- **Don't** use green, purple or red for decoration, links, charts or headings; they are equipment states.
- **Don't** use blue or navy as an equipment state; navy is the brand and carries the actions.
- **Don't** use red for a positive or primary action.
- **Don't** put #ED1C24 or the logo gradients in text, buttons or states; they live only in the logo and the login tags.
- **Don't** add a gradient outside the login tags, a second accent colour or a grey KPI tile.
- **Don't** add a label or eyebrow above the `h1`; the section label style belongs to `h2` only.
- **Don't** use icon fonts or glyph icons. The navigation and the icon buttons use the Lucide SVG icons of `assets/icons` (`ux_icon()`); the small marks (chevrons, pin holes) stay CSS borders.
- **Don't** show a club colour or theme: club identity is the logo only.
- **Don't** add a second theme control; light and dark follow the device setting unless the person chooses otherwise in the user menu.
- **Don't** add a second duration or easing curve.
- **Don't** add shadows other than `--shadow-plate` and `--shadow-lift`.
- **Don't** colour the printed band of a banded bib unless the word is an equipment state.
