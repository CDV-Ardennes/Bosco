# 0016. Front-end assets and JavaScript

- Status: Accepted
- Date: 2026-12-13
- Amended: 2026-12-26 (driver.js for the guided tour, issue #53)
- Amended: 2026-12-27 (PDF.js for the usage guides, ADR 0037)

## Context

The pages are rendered on the server with Twig, and AssetMapper serves the
assets. No ADR said what the front end may use. The design brief said "plain
CSS, no build step", and it was read as "as little JavaScript as possible".
That was not the intent: the constraint is the build step, not JavaScript.

## Decision

- AssetMapper and the importmap serve the CSS and the JavaScript. Nothing needs
  a build step: no Webpack Encore, Vite, npm build, TypeScript or JSX
  compilation.
- JavaScript is allowed. It is written as ES modules in `assets/`, and it runs
  in the browser as it is.
- Stimulus (`symfony/stimulus-bundle`) and the Symfony UX packages that work
  with AssetMapper (Turbo, Autocomplete, Live Components...) are allowed.
  Third-party packages are added with `bin/console importmap:require`.
- driver.js (MIT) shows the guided tour of the dashboard. The `tour` controller
  imports it with its CSS, and is lazy (`stimulusFetch: 'lazy'`): the browser
  loads driver.js on the dashboard only.
- PDF.js (Apache-2.0) shows the usage guides, in the lazy `pdf-viewer`
  controller. Its WebAssembly decoders are in `assets/pdfjs/` (ADR 0037).
- Behaviour that belongs to an element of the page goes in a Stimulus
  controller, not in `assets/app.js`.
- The CSS stays plain CSS, in `assets/styles/`.

## Consequences

- Stimulus is not installed yet. The first controller installs
  `symfony/stimulus-bundle`.
- `assets/app.js` holds two behaviours written before this decision: the menu
  toggle of the rail and the focus on the error summary of a form. They can
  move to Stimulus controllers. ADR 0025 replaces the menu toggle with the
  `drawer` and `rail` controllers.
- A package that ships only source that needs a build step can't be used.
