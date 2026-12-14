# 0019. Pagination

- Status: Accepted
- Date: 2026-12-14

## Context

Issue #24 shows the first 10 pieces of equipment on the page of a category,
with a link to the full list. An association can own hundreds of pieces of
equipment, so the full list needs pages. No list of the application had pages
before.

ADR 0009 says that a controller that only displays data calls the repository
directly. ADR 0001 says that the Domain layer doesn't depend on Symfony
services, HTTP or the database client.

## Decision

- Lists are paginated with Pagerfanta: `pagerfanta/core`,
  `pagerfanta/doctrine-orm-adapter`, `pagerfanta/twig`, and
  `babdev/pagerfanta-bundle` for the Symfony integration.
- A repository interface of the Domain returns one page as
  `Pagerfanta\PagerfantaInterface<T>`:
  `EquipmentRepository::paginateByAssociation(AssociationId, ?CategoryId, int $page, int $maxPerPage)`.
  `pagerfanta/core` has no dependency on Symfony or Doctrine, so the Domain can
  use it, like `symfony/uid`. The method takes the `AssociationId` (ADR 0003).
- The Doctrine repository builds the pager from a query builder with
  `Pagerfanta\Doctrine\ORM\QueryAdapter`. The list and the paginated list share
  one private method that builds the query, so they sort and filter the same
  way. When the query joins only many-to-one associations,
  `fetchJoinCollection: false` saves one query per page.
- The page number is the `page` query parameter, read with
  `#[MapQueryParameter] int $page = 1`. The first page has no parameter.
- The number of items per page is a constant of the controller
  (`ListEquipment::MAX_PER_PAGE`, 25). A page that shows the first items of a
  list asks for page 1 with its own size (`ShowCategory::EQUIPMENT_SHOWN`, 10)
  and uses `haveToPaginate()` to know if a link to the full list is needed.
- The bundle turns a page that is out of range, or lower than 1, into a 404. A
  page that is not an integer is a 404 too (`#[MapQueryParameter]`).
- `{{ pagerfanta(pager) }}` renders the page links with the Twig view and one
  template for the application, `templates/_pager.html.twig`
  (`config/packages/babdev_pagerfanta.yaml`). The French "Précédent" and
  "Suivant" come from the translations of the bundle.

## Consequences

- The Domain depends on `pagerfanta/core`. A repository test can check the
  number of results and the content of a page without HTTP.
- A new paginated list needs a `paginateXxx()` method in its repository, a page
  size constant in its controller, and `{{ pagerfanta(pager) }}` in its
  template. It doesn't need a new pager template or new translations.
- The list stays one query for the count and one for the page. A list that
  joins a one-to-many association must keep `fetchJoinCollection: true`, which
  adds a query for the ids.
