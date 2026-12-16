# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

Responsive web: the same Symfony app is used on desktop and on phones in the field. No native app is planned.

## Users

- **Association admins and equipment managers.** Volunteers who run the material of their association in their free time: inventory, availability, bookings, repairs, replacements and maintenance. Bosco exists to ease their job.
- **People who report damage.** Members or instructors who find a broken item and report it on the spot, usually from a phone, at the boathouse, the locker or the slope.
- **Platform administrators.** A small team that registers and manages every association on the installation.

Undecided: whether ordinary members browse availability and book items themselves.

## Product Purpose

Bosco manages the lifecycle of the equipment of French associations, sport items and other material: inventory, availability, booking, damage reports, and the follow-up of replacements and maintenance. Success means a volunteer knows what the association owns, what state it is in and who has it, without keeping a spreadsheet up to date by hand.

## Positioning

- Free and open source (AGPL-3.0-or-later), for volunteer-run associations with no budget.
- The assistant (chatbot) will be a paid option, because each message uses an AI model that its provider bills. Every other feature stays free for non-profit associations.
- A public site (landing, features, pricing) explains Bosco to visitors, and a shared demo association lets them try it without an account (ADR 0033).
- Made for French associations: RNA and SIRET numbers, French vocabulary, French-only interface.
- Built for volunteers who use it occasionally and get no training.
- One installation serves thousands of small associations (multi-tenant, for example run by a federation), and each association sees only its own data.

## Operating Context

- Admin work happens on a computer, between other volunteer tasks.
- Damage reports and checks happen on a phone, outdoors or in storage rooms, often in a hurry.
- Each user belongs to one association; URLs carry the association slug. Platform admins have no association.

## Capabilities and Constraints

- Business areas: Inventory, Booking, Availability.
- Built today: equipment and categories with custom attributes, inventory sessions from a phone, QR codes and sticker sheets, public item pages, defect reports without an account, maintenance, valuation, a printable inventory book, real-time notifications, CSV import, the assistant and the MCP server, the contact form, the public site and the demo.
- Planned (README): booking and availability.
- Stack: Symfony 8.2, PHP 8.4, Twig, AssetMapper, plain CSS, PostgreSQL. Server-rendered pages.
- Front end (ADR 0016): no build step (no Webpack or Vite). JavaScript through AssetMapper is allowed, with Stimulus and the Symfony UX packages.
- Interface text is in French and goes through Symfony translations (`translations/messages.fr.yaml`).
- Code, comments and technical docs are in English.

## Brand Commitments

- Name: Bosco.
- Voice: plain, factual French. No marketing tone.
- Developed and distributed by CDV Voile Ardennes. The CDV Voile Ardennes logo appears on the login page and at the bottom of the navigation.

## Evidence on Hand

- Demo associations in the fixtures: Club de Voile des Vieilles-Forges de Charleville-Mézières (CVVFCM), Ski club de Lanildut. The Ski club de Lanildut is also the public demo in production, reset every night.
- Screenshots of the fixtures on the features page, in `assets/images/screenshots/`.
- No testimonials, usage numbers or press. Do not invent any.

## Product Principles

1. Ease the job of volunteers: every screen must work for someone who opens Bosco once a month with no training.
2. A damage report must be quick to send from a phone, in the field.
3. Each association sees only its own data, and the interface never suggests otherwise.
4. Stay free and usable by the smallest association, with no setup cost. Only the assistant is paid, because its AI model costs money for each message.
