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

<!-- Recorded from the build (assets/styles/tokens.css, base.css, shell.css, components.css, app.css). The tokens in assets/styles/tokens.css are the source; this file explains them. The style guide at /_design (dev and test only) shows every component. -->

## Overview

**Creative North Star: "The Race Bib"**

Every piece of equipment wears its number like a race bib or a sail number: big, black, unmissable, with a coloured band on top that says its state. The interface is race-day material: an ink-black rail on the left, a pale grey ground, and white plates pinned on it. The number or the name on the plate is the first thing a volunteer reads, and the band colour is the second.

The system refuses the category default of a SaaS admin: grey KPI tiles, a blue accent, gradient cards and icon-led navigation. Colour is not decoration. A colour on a plate is a state, and the only other colour is Bosco's red. Black carries the weight: the rail, the primary action, the numbers.

Light and dark follow the device setting (`prefers-color-scheme`) by default. The theme selector of the rail footer lets a person force light or dark; the browser keeps the choice. In dark mode the ground and plates become dark greys, ink becomes off-white, and the rail stays the darkest surface, set off from the page by a 1px rail line.

**Key Characteristics:**
- White bib plates with two pin holes and a 10px top band that carries the state; the number is the focal element.
- Archivo for text, Archivo Narrow for numbers only.
- Black for primary actions, red for Bosco's mark and for what needs attention.
- One motion duration and one easing.
- Flat, with one soft plate shadow; no gradients, no decorative imagery.

## Colors

A near-monochrome race-day palette: ink, grey ground and white plates, with four state colours that appear only as a state.

### Primary
- **Ink** (#111311, dark #f0f1ee): text, headings, the primary button, the focus ring, the band of a bib without a state, and the "out of service" state.
- **Bosco Red** (#d10027, dark #ff5a6d): the full stop of the "Bosco." mark, the "to repair" state, destructive actions, form errors, late values and count badges.
- **On Red** (#fff, dark #111311): text on a red fill (danger button hover, count badge). In dark mode the text turns ink-black, because white on the lighter dark red does not reach 4.5:1.

### Secondary (equipment states)
- **Available Green** (#18804a, dark #46c47f): the band of an available item; with its tint (#e2f2e8), the success flash.
- **Out Blue** (#1f4fa3, dark #7aa3f0): the band of an item that is out or booked.
- **To repair** is Bosco Red, and **out of service** is Ink: `--color-repair` and `--color-retired` are aliases, not new hues.

### Neutral
- **Race-day Ground** (#f1f2ef, dark #1c1f1c): the page background.
- **Plate White** (#fff, dark #272a27): bibs, plates, tables, inputs.
- **Sunk Grey** (#e6e8e3, dark #212421): table headers, row hover, secondary button hover.
- **Ink Soft** (#3a3e3b): input borders, primary button hover.
- **Muted** (#5c615d, dark #a7aca8): secondary text, labels of definition lists, table headers.
- **Line** (#d9dbd5, dark #353935): hairline rules, pin hole rims, dashed empty plates.
- **Rail** (#111311, dark #0b0c0b): the navigation rail, with its own text (#e8e9e6), muted (#a3a8a4), hover (#232623) and line (#2e322e) colours. The current link is a white plate with ink text.

### Named Rules
**The State Band Rule.** A state colour (green, blue, red, ink) appears only as the state of a piece of equipment: the top band of a bib or the small band of a state tag. A plate with no state keeps an ink band, and so does a banded bib that prints a word that is not a state.

**The One Red Rule.** Red is Bosco's mark and the signal "look at this": to repair, delete, error, late, a count to handle. It is never used for decoration or for a positive action.

**The Black Action Rule.** The primary action is an ink button. There is at most one primary action per page header; other actions are secondary (outlined in ink).

## Typography

**Text Font:** Archivo (variable, 400 to 800), with system-ui and sans-serif as fallback. A grotesque with enough weight at 800 for headings, plain at 400 for reading.

**Number Font:** Archivo Narrow (variable, 600 to 700), with Archivo as fallback. The condensed cut of the race number: bib numbers, ranks and values in results, club initials. Both fonts are self-hosted woff2 in `assets/fonts`, one file per subset (latin, latin-ext).

### Hierarchy
- **Display** (800, 3rem, -0.03em): the "Bosco." mark on the login page only.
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

- **Shell:** a two-column grid, a 15rem ink rail and the page (`minmax(0, 1fr)`). The rail is sticky and full height; its colour runs down the whole page. The page content has a maximum width of 80rem and padding of 2rem 3rem 4rem.
- **Rail edge:** a 1px rail-line border on the inline end of the rail.
- **Narrow screens (48rem and below):** the rail becomes a compact top bar: the mark, the club (2rem badge, name in one muted line with an ellipsis) and a "Menu" button. The button opens the navigation and the footer (`.sidebar.is-open`). The button exists only when JavaScript runs (`.has-menu-toggle` on `<html>`, set by `assets/app.js`); without JavaScript the rail stays expanded. The page padding becomes 1.5rem 1rem 3rem.
- **Page header:** title and context on the left, actions on the right, aligned to the bottom; one column below 40rem.
- **Bib grid:** `repeat(auto-fill, minmax(12rem, 1fr))` with a 1rem gap.
- **Dashboard:** one column: the page header, then the category bibs. Below 48rem, the bib grid has two columns with a 0.75rem gap.
- **Spacing:** one scale in 4px steps (0.25, 0.5, 0.75, 1, 1.5, 2, 3, 4rem). Sections inside a page are 2rem to 3rem apart; items inside a section are 0.75rem to 1rem apart.
- **Forms:** one field per row, inputs at most 32rem wide, 1.5rem between fields. A form on a plate is at most 40rem wide.

## Elevation & Depth

Flat. Plates sit on the ground with one soft shadow, the way a bib lies on a jersey. There is no layering beyond that.

**Shadow Vocabulary:**
- `--shadow-plate` (`0 1px 2px rgb(17 19 17 / 0.12)`, dark `0 1px 2px rgb(0 0 0 / 0.5)`): every plate, bib, table and results list.
- `--shadow-lift` (`0 6px 14px rgb(17 19 17 / 0.14)`, dark `0 6px 14px rgb(0 0 0 / 0.55)`, with `translateY(-2px)`): only on the hover of a bib that is a link. With reduced motion the shadow stays and the movement goes.
- Focus on inputs (`0 0 0 2px plate, 0 0 0 4px ink`): a ring, not an elevation.

### Named Rules
**The Pinned Plate Rule.** A plate lifts only when the whole plate is a link and the pointer is on it. Nothing else floats.

## Shapes

- **Plates and bibs:** gently rounded (6px, `--radius-plate`). The printed band of a banded bib is 1.5rem high (`--band-text`) and keeps the top corners of the plate.
- **Controls** (buttons, inputs, rail links, flashes): 4px (`--radius-control`).
- **Pills and circles:** the count badge (999px) and the club badge (50%).
- **Pin holes:** two 0.45rem circles in the ground colour with a 1px line rim, 0.5rem from each side, just under the band. They show the ground through the plate.
- **Borders:** 1px line for rules, 2px ink for button outlines and the table header rule, 2px dashed line for empty states.
- **Chevrons:** drawn with two 2px borders and a rotation (back link). No icon font, no glyphs.

## Components

### Bib (signature)
The race bib: the unit that shows a piece of equipment, a category or a count.
- **Shape:** a plate (6px radius, plate shadow) with a 10px band on top, painted as a background so it follows the radius. Padding 26px (band plus 1rem) on top, 1rem on the sides and bottom. Two pin holes under the band.
- **Content:** the number is the focal element. `bib__number` (Archivo Narrow 700, 2.75rem, or 3.75rem with `bib--large`), then `bib__title` (Archivo 700, 1.25rem), `bib__label` (700) and `bib__meta` (0.875rem, muted).
- **Banded:** `bib--banded` replaces the 10px band with a 1.5rem `bib__band` that prints one word in uppercase plate-coloured text. The band stays ink when the word is not an equipment state. The pin holes move under the wider band. No page uses it at the moment: the dashboard shows the categories as plain bibs, with their position as the number.
- **States:** `bib--available` (green band), `bib--out` (blue), `bib--repair` (red), `bib--retired` (ink). Without a modifier the band is ink.
- **Link:** when a bib contains a link, the whole plate is the target (the link's `::after` covers it). Hover lifts the plate by 2px with `--shadow-lift`; focus draws a 2px ink outline around the plate. With `prefers-reduced-motion: reduce` the plate does not move.
- **Empty:** `bib--empty` has no band, no pin holes and no shadow, and a 2px dashed line border. It invites to add the first item.
- The login form is a bib too: the band sits on top of the form plate.

### State tag
The band of a bib at text size, for tables and lists: a 1.1rem by 0.8rem swatch whose top 40% is the state colour, followed by the state name (600). The "to repair" tag also colours its text red.

### Results
A list ranked like a race result, on a plate. Each row has the rank (Archivo Narrow 700, 1.25rem, muted), the name (600) with an optional muted detail, and a value (Archivo Narrow 700, tabular). `results__value--late` turns the value red. Rows are separated by 1px lines. `results--plain` drops the rank column: the rows are facts (counts, totals), not a ranking. A name in a results row can be a link, underlined on hover only. The platform dashboard uses a plain results list for its quick links.

### Buttons
- **Primary** (`.button`, and a `<button type="submit">` without a class in a form): ink background, on-ink text, 700, 2px ink border, 4px radius, minimum height 2.75rem. Hover: ink soft.
- **Secondary** (`.button--secondary`): transparent, ink text, 2px ink border. Hover: sunk background.
- **Danger** (`.button--danger`): transparent, red text, 2px red border. Hover: red background, on-red text.
- **Disabled:** 45% opacity, `not-allowed` cursor.
- `.actions` groups buttons with a 0.75rem gap.

### Menu button
A list of more than 2 actions on one subject (a row of a table, the state of an equipment) opens from one secondary button, so that the row stays short. A list of 1 or 2 actions keeps its buttons. The partial is `templates/_action_menu.html.twig`.
- **Button:** a secondary button with a chevron drawn with CSS borders, pointing down. In a unit row, its accessible name includes the unit ("Actions : unité M1").
- **Menu:** an HTML popover. The browser opens it, and closes it on Escape or on a click outside, without JavaScript. CSS anchor positioning places it 0.25rem under the button, and flips it above or to the left when the screen is too small. Without anchor positioning, the browser shows it in the middle of the screen. A plate (6px radius, 1px line, `--shadow-plate`), 0.25rem padding, at least 14rem wide.
- **Items:** the full width of the menu, minimum height 2.75rem, label typography (600, 0.875rem), left aligned, 4px radius. Hover: sunk background. A destructive item (`menu__item--danger`) has red text, and a red background with on-red text on hover, like the danger button. It comes last in its group.
- **Groups:** when the menu holds two kinds of actions, each group starts with a muted section label (800, 0.8125rem, uppercase, 0.1em tracking). A 1px line separates the groups.
- **Motion:** the menu fades in and moves down by 0.25rem, with the one duration and easing curve.

### Pager
The page links under a long list (`templates/_pager.html.twig`, rendered by `{{ pagerfanta(pager) }}`, ADR 0019). It shows only when the list has more than one page.

- **Items:** at least 2.75rem by 2.75rem, 700, tabular figures, 4px radius, a 2px line border. Hover: sunk background and ink border.
- **Current page:** an ink plate with on-ink text (`pager__item--current`, `aria-current="page"`), like the current link of the rail.
- **Steps:** « Précédent » and « Suivant » have 1rem side padding. The first page has no « Précédent », the last page no « Suivant ».
- **Gap:** a muted ellipsis between distant pages, hidden from screen readers.
- The page numbers are not equipment numbers: they stay in Archivo, not Archivo Narrow.

### Danger zone
A destructive action stands alone at the end of the page: 3rem below the content, above a 1px line, with a short muted explanation on the left and the danger button on the right.

### Inputs and forms
Every Symfony form goes through the theme `templates/form/theme.html.twig`. A field is its label, its help, its widget, then its errors, 0.5rem apart, with 1.5rem between fields.

- Inputs: 1px ink-soft border, 4px radius, plate background, at least 2.75rem high, as wide as their field. Focus replaces the outline with a 2px plate gap and a 2px ink ring. A wrong input gets a red border.
- Labels are 600 at 0.875rem. An optional field adds a muted "(facultatif)" in its label; a required field has no mark. Help text is muted at 0.875rem, between the label and the input.
- Errors are a red list at 0.875rem, 600, under the input. When two fields or more are wrong, or the form itself has an error, a summary opens the form: a red-tint box with a 2px red border, a title that counts the errors, and a link to each wrong field. After the submission, the focus moves to the summary, or to the only wrong field.
- Expanded choices are a fieldset of choice plates: 3rem high, 2px line border, ink border when chosen, dashed when the field is locked. A choice of equipment state shows its state tag (block prefix `equipment_state`). A choice that needs an explanation shows it under its name, one plate per line (block prefix `processing_mode`).
- A long form is split in titled sections (`.form-section`, an `h2` section label, a 1px line between sections). Two short fields sit side by side in a `.field-group`, and stack on a phone.
- A form ends with `.form-actions` above a 1px line: the primary button, then a muted "Annuler" link. On a phone, the buttons take the full width.

### Navigation rail
Ink background. From top to bottom: the "Bosco." mark (800, 1.5rem, white, red full stop), the club block, the two-level navigation, and the footer with the user, the theme selector and the logout button.
- **Links:** minimum height 2.5rem, 600, 4px radius. Hover: rail hover. Current page (`aria-current="page"`): a white plate with ink text.
- **Narrow screens:** a compact top bar with a "Menu" button (rail-line border, white 700 text) that folds the navigation and the footer.
- **Groups:** a title over its links, always open. The title is an `h2` in the section label style (800, 0.8125rem, uppercase, 0.1em tracking) in rail muted, 1.5rem above the group, and its list carries `aria-labelledby`. The links of a group are not indented and keep weight 600.
- **Focus:** white outline inside the rail.
- **Logout:** an outlined rail button (1px rail line).
- **Theme selector:** "Auto", "Clair" and "Sombre" in one segmented bar of radio buttons (1px rail line, 4px radius at the ends). The chosen segment is a white plate with ink text, like the current link. The selector shows only when JavaScript runs.

### Club badge
Club identity is a logo only. Until associations can upload a logo, a white circle (2.5rem) shows up to three initials of the association name in Archivo Narrow 700, skipping short French words ("de", "des", "la"...). It sits in a block with a 1px rail-line border, next to the club name.

### Page header and back link
The page header holds the `h1`, an optional muted context line, and the actions. The back link (0.875rem, 600, muted, ink on hover) is a drawn left chevron and a label, placed above the header.

### Plate, table and definition list
`.plate` puts content that is not a bib (a form, a definition list) on a plate with 1.5rem padding. A form on a plate is at most 40rem wide. Tables are plates: a sunk header row with a 2px ink rule, 1px line between rows, sunk hover. Definition lists are a two-column grid of muted labels and values.

### Flash and count
Flashes are 4px-radius boxes with a 1px border: green border and green tint for success, red border and red tint for errors, ink text in both. The count badge is a red pill with on-red 700 text at 0.8125rem, on a navigation link or after a section title. It counts what waits for an action, such as the draft sheets of an inventory, which block its closing.

### Empty state
`.empty`: a 2px dashed line border on a 6px radius, muted centred text, 2rem by 1.5rem padding.

### Sticker sheet
`.sticker-sheet__page` prints the QR codes of the units of an equipment as 40 × 40 mm `.sticker` cells, 4 columns, on white paper with ink text in both themes. A sticker holds the QR code (27 mm, smaller when the label wraps) and the unit label under it, in Archivo Narrow 700 at 9pt with tabular figures. Thin dashed lines (0.2 mm, muted) are the cut marks, shared by two neighbours. On paper, the named page `sticker-sheet` (A4, 8 mm by 10 mm margins) holds 28 stickers, and the template starts a new page every 28 units, so that no sticker splits between two pages.

## Do's and Don'ts

### Do:
- **Do** show a piece of equipment as a bib, with its number in Archivo Narrow and its state as the band colour (`bib--available`, `bib--out`, `bib--repair`, `bib--retired`).
- **Do** keep the band ink (`--color-ink`) when the bib has no state.
- **Do** use the ink button (`.button`) for the one primary action of a page, and `.button--secondary` for the others.
- **Do** put a destructive action alone in a `.danger-zone`, as a `.button--danger` outlined in red.
- **Do** group a list of more than 2 actions in a menu button, and keep a list of 1 or 2 actions as buttons.
- **Do** animate with `var(--duration)` (160ms) and `var(--ease)` (`cubic-bezier(0.16, 1, 0.3, 1)`), and only `background-color`, `color`, `box-shadow` and `transform`. Under `prefers-reduced-motion: reduce`, transitions are cut and nothing moves.
- **Do** put text on a red fill in `var(--color-on-red)`, never a fixed white.
- **Do** make the number the focal element of a bib; the title sits under it in Archivo.
- **Do** take every colour, size and space from the tokens in `assets/styles/tokens.css`, so that dark mode follows.
- **Do** show the club with its logo, or with the white initials badge until logos exist.
- **Do** write interface text in French through `translations/messages.fr.yaml`. The style guide (`templates/design/system.html.twig`) is the exception: it documents the system for the team.
- **Do** follow the writing rules of AGENTS.md (section Writing) in this file, in comments and in docs: plain, factual English, one idea per sentence, and no em-dashes.

### Don't:
- **Don't** use green, blue or red for decoration, links, charts or headings; they are equipment states.
- **Don't** use red for a positive or primary action.
- **Don't** add a second accent colour, a gradient card or a grey KPI tile.
- **Don't** add a label or eyebrow above the `h1`; the section label style belongs to `h2` only.
- **Don't** use icon fonts or glyph icons; draw the few marks (chevrons, pin holes) with CSS borders.
- **Don't** show a club colour or theme: club identity is the logo only.
- **Don't** add a second theme control; light and dark follow the device setting unless the person chooses otherwise in the rail footer.
- **Don't** add a second duration or easing curve.
- **Don't** add shadows other than `--shadow-plate` and the `--shadow-lift` of a bib link.
- **Don't** colour the printed band of a banded bib unless the word is an equipment state.
