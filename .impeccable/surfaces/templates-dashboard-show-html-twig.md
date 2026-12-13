---
version: 1
slug: "templates-dashboard-show-html-twig"
primary_target: "templates/dashboard/show.html.twig"
related_targets: ["templates/layout.html.twig","templates/layout/_sidebar.html.twig"]
---

# Surface brief: association dashboard and the Bosco design system

- Scope: the design system of Bosco (tokens, shell, components), proven on the association dashboard, applied to every existing page (login, sidebar, dashboards, categories, platform associations), and shown in full on a dev and test only style guide page (`/_design`) with sample data marked as such.
- Mode: Operate.
- Audience: volunteer equipment managers of French associations, on a computer, about once a month, no training. Members on phones outdoors.
- Job of the dashboard today: show the association, its categories and how each is tracked, its members, and the way to the inventory. Only real data: loans and damage reports do not exist yet, and the dashboard does not show placeholders for them.
- Constraints: Symfony Twig, AssetMapper, plain CSS, no build step (no Webpack or Vite; JavaScript, Stimulus and Symfony UX are allowed, ADR 0016), French interface through translations, light and dark from the device setting, club identity is logo only (initials badge until a logo field exists). Must not feel like corporate ERP, a government form, or a toy.
- Open decisions: logo upload, member self-service booking.

## Direction contract

THESIS: Every piece of equipment wears its number like a race bib or a sail number: big, black, unmissable, with a coloured band on top that says its state. Refuses the category default of grey KPI tiles and a blue accent.

OWN-WORLD: Ink-black rail, pale race-day grey ground, white bib plates with two pin holes and a coloured top band. Archivo for text, Archivo condensed for numerals and bib numbers. State bands: green available, blue out or booked, red to repair, ink out of service. Red is also Bosco's mark (the full stop of "Bosco."), and black is the primary action.

STORY: The manager logs in, sees the club and its categories as bibs with how each is tracked, sees the member count, and goes to a category or the inventory. Later surfaces add items out, returns ranked like results, and damage reports as the top bib.

FIRST VIEWPORT: Black rail left (brand, club badge with initials, two-level navigation, user and logout at the bottom). Page header: club name as h1 with the date. A row of category bibs (number = position, name, tracking mode band), then a results-style list of members count and quick actions. Primary action "Nouvelle catégorie" top right in black.

FORM: Race bibs (dossards and sail numbers), my own grounded candidate, picked by the user over the assigned key board in re-roll round 1. seed:0737d74b4542f961.

FINISH: "unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"
