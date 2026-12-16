# 0002. Docker Compose and Makefile

- Status: Accepted
- Date: 2026-12-10

## Context

Developers and agents need the same environment, with one command to start it
and one command per check. Layline already has a setup that does this.

## Decision

Bosco uses the same setup as Layline:

- `Dockerfile`: FrankenPHP image, target `app`. The `www-data` user takes the
  host user id (`EXTERNAL_USER_ID`), so files written in the container belong to
  the developer.
- `compose.yaml`: `php` (web server), `worker` (`messenger:consume async`),
  `database` (PostgreSQL) and `gotenberg` (the PDF documents, ADR 0032, with
  no published port). `compose.override.yaml` adds the dev settings: source
  mounted in `/app`, Xdebug, FrankenPHP worker restart on file change,
  published database port. FrankenPHP hot reload is off: it needs a Mercure
  hub, and Bosco doesn't run one.
- `.infra/docker/`: Caddyfile, PHP ini files, entrypoint and local TLS
  certificate (made with `mkcert`, not versioned). The entrypoint waits for the
  database. It runs the migrations only when `APP_ENV=dev`: in production, a
  Helm Job runs them (ADR 0028).
- `Makefile`: the only entry point. Every target runs inside the containers
  through `docker compose exec`. Ports are Make variables
  (`make up HTTP_PORT=8080`). `make help` lists the targets.
- `composer reset` and `composer reset-test` scripts rebuild a database:
  drop, migrate, set up Messenger transports, load fixtures.

## Consequences

- Nobody needs PHP or PostgreSQL on the host. The Symfony CLI is not used to run
  the app.
- Commands documented for this project use `make` targets, or
  `docker compose exec php ...` when no target exists.
- `.configured` marks a done first run. `make clean` removes it with all the
  data.
