---
version: 1
slug: "templates-site-landing-html-twig"
primary_target: "templates/site/landing.html.twig"
related_targets: ["templates/site/features.html.twig","templates/site/pricing.html.twig","templates/public/_layout.html.twig"]
---

# Surface brief: the public site (landing, features, pricing)

- Scope: three public pages of issue #49, `/`, `/fonctionnalites`, `/tarifs`, on the public layout with a header nav and the footer of #57. The demo button posts to `/demo`.
- Mode: Persuade.
- Audience: volunteers of a French association who look for a way to track their material; no account yet. Some are already users and go to « Mon espace ».
- Job: say what Bosco is, show it at work on a computer and on a phone, say what it costs and who makes it, and lead to « Inscrire mon association » (contact form) or « Essayer la démo ».
- Proof: real screenshots of the fixtures (CVVFCM, ski club), light and dark, desktop and phone. No testimonials, numbers or invented facts (PRODUCT.md).
- Constraints: DESIGN.md (race bib world) unchanged; Twig, plain CSS, no build step; WCAG 2.2 AA; mobile first; French only.
- Open decisions: none.

## Direction contract

THESIS: Bosco is used in two places, the office and the slope, and the landing page shows both at once: a phone with the defect report form laid over the desktop dashboard. Refuses the SaaS hero with an abstract illustration, a gradient and a row of icon cards.

OWN-WORLD: The race bib world of DESIGN.md: blue-grey ground, white plates, flat navy for the header links, the primary button and the facts band, Archivo 800 headlines, Archivo Narrow numbers, the red full stop of « Bosco. ». Screenshots are framed as plates with the lift shadow; the phone is an ink-dark device frame.

STORY: The visitor reads what Bosco is in one sentence, sees the dashboard and the phone form, reads the three facts (free, open source, made by volunteers), scans the features and follows one to its section, then registers the association or tries the demo.

FIRST VIEWPORT: Header with the mark, « Fonctionnalités », « Tarifs » and « Se connecter » or « Mon espace » on the right. Below, two columns from 64rem: h1 (display size) with the lead, the navy primary « Inscrire mon association » and the outlined « Essayer la démo », and the three facts in a line; on the right the desktop screenshot with the phone screenshot overlapping its lower right. On a phone: text, buttons, then the phone screenshot alone.

FORM: Phone in the field, position 7 of the grounded list (dealt lead). seed:41294ee468673d3e

FINISH: "unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"
