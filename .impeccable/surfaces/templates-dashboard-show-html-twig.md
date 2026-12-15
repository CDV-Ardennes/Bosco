---
version: 1
slug: "templates-dashboard-show-html-twig"
primary_target: "templates/dashboard/show.html.twig"
related_targets: ["templates/layout.html.twig","templates/layout/_sidebar.html.twig","templates/security/login.html.twig"]
---

# Surface brief: association dashboard and the Bosco design system

- Scope: the design system of Bosco (tokens, shell, components), proven on the association dashboard, applied to every existing page (login, sidebar, dashboards, categories, platform associations), and shown in full on a dev and test only style guide page (`/_design`) with sample data marked as such. Issue #46 replaces the ink-black world with the identity of CDV Voile Ardennes, which develops and distributes Bosco.
- Mode: Operate.
- Audience: volunteer equipment managers of French associations, on a computer, about once a month, no training. Members on phones outdoors.
- Job of the dashboard today: show the association, the inventories in progress, the next maintenance operations and the categories. Only real data.
- Constraints: Symfony Twig, AssetMapper, plain CSS, no build step (ADR 0016), French interface through translations, light and dark from the device setting, club identity is logo only (initials badge until a logo field exists). The CDV Voile Ardennes logo appears on the login page and in the rail footer only; its sails decorate the login page only. Must not feel like corporate ERP, a government form, or a toy.
- Open decisions: logo upload, member self-service booking.

## Direction contract

THESIS: Bosco is the race bib of the CDV Voile Ardennes regatta: every piece of equipment wears its number big, with a band on top that says its state, on the navy and sail colours of the committee that ships it. Refuses the generic SaaS admin: grey KPI tiles, a decorative blue accent, gradient cards.

OWN-WORLD: Flat CDV navy rail (#104273), cool blue-grey ground, white bib plates with two pin holes and a top band. Navy carries every action: primary button, current page, focus ring, band without a state. States: green available, sail purple out or booked, red to repair, deep navy ink out of service. The red sail is Bosco's mark (the full stop of "Bosco.") and the attention signal. Archivo for text, Archivo Narrow for numbers. Gradients exist only in the logo sails of the login page.

STORY: The manager logs in on a page that looks like a CDV Voile Ardennes document cover, sees the club, its inventories, its maintenance and its categories as bibs, and goes to the equipment. The credit "Proposé par CDV Voile Ardennes" closes the rail on every page.

FIRST VIEWPORT: Login: from 64rem, a navy panel on the left three fifths with the logo sails bleeding off its left edge, the white "Bosco." mark with its red full stop and the tagline, and the credit at the bottom; the login bib with its navy primary button on the ground to the right. On a phone, the panel is a band above the form and the credit a navy strip under it. Dashboard: navy rail left (mark, club badge, grouped navigation, user, theme, logout, credit), club name as h1 with the date, sections below.

FORM: The race bib world kept, recoloured by the CDV Voile Ardennes identity. seed: none (pinned) "Bosco is developped and distributed By CDV Ardennes. So, Full rebrand, as this is not a \"client\" declinaison. Altough, try to keep big codes from actual Bosco (the dot logo)" The confirmed answers pin the first surface: "Flat navy (Recommended)" rail; "Sail purple (Recommended)" for the out state; "Keep Archivo (Recommended)"; "Keep, recolour (Recommended)" for the bib; the logo on "Login page" and "Rail footer"; the sail motif on the "Login page only (Recommended)".

FINISH: "unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"
