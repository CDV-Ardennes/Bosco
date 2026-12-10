# 0010. Controllers

- Status: Accepted
- Date: 2026-12-10

## Context

ADR 0001 puts thin controllers in `Infrastructure/Controller/`, but it doesn't
say how to write them. The first controller of Bosco grouped the five actions
of a CRUD in one class that extends `AbstractController`. A class like this
injects the services of every action, and the helpers of `AbstractController`
hide the services that an action uses (Twig, the form factory, the router...).

## Decision

- One controller class per action. The class is `final readonly`, has an
  `__invoke()` method, and carries the `#[Route]` attribute (with its name,
  requirements and methods) on the class.
- The class doesn't extend `AbstractController`. The constructor receives the
  services that the action uses: the use cases and repositories, and the
  Symfony services such as `Twig\Environment`, `FormFactoryInterface` and
  `UrlGeneratorInterface`.
- `__invoke()` receives the data of the request: the `Request`, the route
  parameters, the current `Association` (ADR 0007), and the arguments mapped
  with `#[MapRequestPayload]` or `#[MapQueryString]`.
- The controllers of a context go in `Infrastructure/Controller/<Context>/`.
  The class is named after the action, a verb and a noun:
  `Infrastructure/Controller/Category/CreateCategory.php`. When the name is
  the same as the use case it calls, the controller imports the use case with
  an alias (`CreateCategory as CreateCategoryUseCase`).
- A controller that renders a form returns the status 422 when the form is
  submitted and not valid, like `AbstractController::render()` does.
- Attributes that apply to an action (`#[IsGranted]`, `#[IsCsrfTokenValid]`...)
  go on the class.

## Consequences

- Each action shows the services it depends on in its constructor, and a test
  can build it with doubles.
- A CRUD needs five classes instead of one. Code that several actions share,
  such as converting a `XxxException::notFound()` to a 404, is repeated in each
  class. If this repetition grows, a later ADR can add a value resolver or a
  shared service for it.
- Without `AbstractController`, an action writes a few more lines: it builds the
  `Response` and the `RedirectResponse`, calls `createView()` on the form, and
  gets the flash bag from the session.
