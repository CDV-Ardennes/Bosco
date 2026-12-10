# 0006. Continuous integration

- Status: Accepted
- Date: 2026-12-10

## Context

Pull requests go to `main` (see the README). Each one must pass the checks of
`make qa`, and the production image must still build.

## Decision

GitHub Actions runs `.github/workflows/ci.yaml` on each pull request and on each
push to `main`. It has three jobs, which run in parallel:

- **Code quality**: php-cs-fixer (the same Docker image as `make cs-check`),
  `lint:container`, `lint:yaml`, `lint:twig`, `doctrine:schema:validate
  --skip-sync` and PHPStan. PHPStan reads the dev container, so the job warms
  the dev cache first.
- **Tests**: a PostgreSQL 18 service, `composer reset-test`, a check that the
  migrations give the schema of the mapping, then PHPUnit.
- **Docker image**: builds the `app` target of the `Dockerfile`, with the GitHub
  Actions cache. The image is not pushed.

The jobs install PHP with `shivammathur/setup-php`, not Docker Compose. The
PHP version and the extensions match the `Dockerfile`.

## Consequences

- When the `Dockerfile` changes its PHP version or extensions, `ci.yaml` must
  change too (`PHP_VERSION` and `PHP_EXTENSIONS`).
- Publishing the image to a registry needs a new job and a decision on tags.
