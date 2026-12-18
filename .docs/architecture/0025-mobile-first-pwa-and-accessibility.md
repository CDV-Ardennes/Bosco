# 0025. Mobile-first layout, installable app and accessibility

- Status: Accepted
- Date: 2026-12-15
- Amended: 2026-12-18 (the club block opens the menu of the association, issue #91)

## Context

Members use Bosco next to the equipment: in a boat shed, on a pontoon, during an
inventory session. The device in their hand is a phone. The CSS was written for
a desktop screen, with a few `max-width` queries that folded the rail. The
tables overflowed on a phone, the app couldn't be installed, and nobody had
checked the keyboard navigation or the accessibility of the pages (issue #41).

## Decision

### Mobile-first CSS

- The base rules of `assets/styles/` target a phone of 320 px. Larger screens
  are added with `min-width` queries only. No `max-width` query stays, except
  in print styles.
- Two breakpoints:
  - `40rem`: a wide phone or a tablet. The tables show as tables, and the page
    header puts its actions next to the title.
  - `64rem`: a desktop. The navigation is a sidebar on the left, and the top
    bar is hidden.
- A custom property can't be used in a media query, and `@custom-media` needs a
  build step (ADR 0016). The two values are written as literals, and the comment
  at the top of `tokens.css` lists them.
- Every page in scope works from 320 px wide, with no horizontal scroll of the
  page (WCAG 1.4.10).
- Every interactive element has a touch target of 44 × 44 px at least
  (`--target-min`).
- Below `40rem`, a data table shows each row as a card. The table keeps its
  markup. Each `td` has a `data-label` attribute with the text of its column
  header, and CSS shows it before the value.
- The installed app fills the screen (`viewport-fit=cover`). The top bar, the
  navigation and the chat panel add the safe areas of the device
  (`env(safe-area-inset-*)`) to their padding.

### Navigation

- One `<aside class="sidebar">` holds the navigation. On a desktop it is the
  sidebar, or an icon rail when the user collapses it. On a phone it is a drawer
  over the page, opened by the menu button of the top bar.
- The drawer is not a `<dialog>`. A dialog would need to be the sidebar on a
  desktop and a modal on a phone. The other option, a second copy of the
  navigation, would duplicate the live region of the notification count, which
  the hub refreshes by its id (ADR 0022). While the drawer is open, the
  `drawer` controller sets `inert` on the other parts of the page, so the focus
  stays in the drawer. Escape, a tap outside, the close button and a navigation
  close the drawer, and the focus goes back to the menu button.
- The `rail` controller collapses the sidebar into an icon rail. The rail shows
  the icons of the items, the expand button and the user button. The label of
  each item stays in the page, visually hidden, as its accessible name and its
  tooltip.
- The bottom of the sidebar holds the user button and the credit of CDV Voile
  Ardennes (issue #67). The user button opens the user menu, a popover above
  the button, placed with CSS anchor positioning like the action menu. The menu
  holds the email and the association of the user, the access tokens for a
  member of an association, the theme switch and the logout button. The user
  button is the same on the rail and in the drawer, so the menu is reachable
  everywhere. While a popover is open, Escape closes the popover and not the
  drawer.
- The access tokens are a setting of the user, not a page of the association:
  they are in the user menu, not in the navigation. On their pages, the user
  button is marked as current.
- The name of the association shows on 2 lines at most in the club block. The
  `title` of the block gives the full name.
- For an association admin, the club block is a button that opens the menu of
  the association, a popover below the block, like the user menu. The menu
  holds the pages of the association that are not about the equipment: the
  members (ADR 0011). The navigation has no room left for them at 1366 × 650
  px. On their pages, the club block is marked as current. For a member, the
  club block stays a plain block.
- At 1366 × 650 px (a laptop screen with the browser bars), every link of the
  navigation of an association admin shows without scrolling. The navigation
  keeps its scroll area for smaller screens.
- The collapsed state of the rail and the open state of the chat panel are kept
  in `localStorage` (`bosco.rail`, `bosco.chat-open`). The inline script of
  `base.html.twig` applies them before the first paint, like the theme. The
  open conversation of the chat stays in `sessionStorage` (ADR 0024).

### Icons

- `symfony/ux-icons` renders the icons with `ux_icon()`. The icons come from
  the Lucide set, imported into `assets/icons/` with `ux:icons:import`, and
  committed.
- `iconify.on_demand` is off, so production makes no call to Iconify. An icon
  that isn't imported fails in dev and in the tests. In production, the page
  shows without it.
- An icon next to a text is decorative (`aria-hidden`). An icon without visible
  text has an accessible name on its control.

### Installable app

- One web app manifest serves the whole instance, at `/manifest.webmanifest`.
  Its start URL is `/`, which sends the user to their dashboard. Its colours
  come from the design tokens. Its icons are the mark of the favicon, as PNG
  files in `assets/images/`, served by AssetMapper with versioned URLs.
- A service worker, at `/sw.js`, so that its scope is the whole site. It caches
  one response: the offline page, at `/offline`. When the network fails on a
  navigation, it shows that page. It caches no other page and no data, and the
  app has no offline mode.
- Symfony serves the manifest, the worker and the offline page
  (`Infrastructure/Controller/Pwa`), so that the manifest uses the asset URLs,
  the offline page uses the translations, and functional tests check them. The
  three routes are public (`security.yaml`).
- The offline page has its styles inline, because the worker doesn't cache the
  assets.

### Accessibility

- The target is WCAG 2.2 AA, on the back-office pages of an association and
  on the public pages (login, public defect report). The pages of the super
  admin share the shell but are not audited.
- Each page has a skip link as its first focusable element, the landmarks
  `header`, `nav` and `main`, one `h1`, and a title.
- The focus is always visible. The real-time updates morph the page with
  Idiomorph (ADR 0022), which keeps the focus.
- The chat panel announces the end of an answer in a status region. The stream
  itself is not a live region, so that a screen reader doesn't read every
  chunk.
- The end-to-end suite (ADR 0023) runs axe-core (`@axe-core/playwright`) on
  the pages in scope, in the light and the dark theme, at a phone viewport
  (320 px) and a desktop viewport. It also checks the keyboard paths of the
  skip link, the drawer, the rail and the chat panel.

## Consequences

- A new page uses the base rules for the phone first, adds `data-label` to the
  cells of its tables, and has one `h1`.
- A new icon is imported with `ux:icons:import lucide:<name>`, and committed.
- The `phone` project of Playwright runs the specs of the layout and of the
  accessibility only. The other specs run on the desktop project.
- The installation on Android and iOS is checked by hand on a device. The
  automated tests check the manifest, the worker and the offline page.
