# AGENTS.md

This is a Symfony application. `composer.json` gives the versions of Symfony and
PHP. `symfony.lock` lists the recipes that ran. Check both before you assume
that a package is installed.

## Project

Bosco manages the lifecycle of the equipment of French associations: sport
items and other material. The main business areas are Inventory, Booking and
Availability.

## Architecture decisions

The Architecture Decision Records in `.docs/architecture/` are the reference for
how this project is built. `.docs/architecture/README.md` lists them. Read the
ADRs that apply before you change the structure, add an aggregate or add
infrastructure. Don't copy their content into this file.

- When a task makes or changes an architecture decision, write a new ADR in the
  format of the README, and add it to the index.
- When the code and an ADR disagree, say so. Don't silently follow either one.
- Layline (`../layline`) uses the same architecture and environment. When an
  ADR leaves a detail open, look at how Layline does it before you invent a new
  pattern.

Key ADRs:

- `0001-layered-ddd-architecture.md`: the `Domain` / `Application` /
  `Infrastructure` layers, where each kind of class goes, and the test layout.
- `0002-docker-compose-and-makefile.md`: the Docker and Makefile environment.
- `0005-forms-and-validation.md`: forms bind to data objects, never to
  aggregates, and `#[ValidValueObject]` checks value objects during validation.
- `0016-frontend-assets-and-javascript.md`: AssetMapper with no build step;
  JavaScript, Stimulus and Symfony UX are allowed.
- `0023-test-strategy.md`: the test pyramid, what each level covers, and the
  rule that an end-to-end test is written only when a functional test can't
  cover the case.

## Data model

`.docs/mpd.mermaid` is the physical data model (MPD): a Mermaid `erDiagram` of
the database tables. Update it in the same change as every migration that
creates, alters or drops a table, a column or a foreign key.

- Use the table and column names of the database, not the PHP names.
- Give each column its SQL type, and mark `PK`, `FK` and `UK`.
- Write each relation with its cardinality and the foreign key column as label.
- Leave out the technical tables (`messenger_messages`,
  `doctrine_migration_versions`).

## Installing packages

Before writing infrastructure code or adding a third-party library, check
whether a Symfony component does the job: Lock, Cache, HttpClient, Mailer,
Messenger, Scheduler, RateLimiter, Workflow... Usually there is one, and
`composer require` installs it.

## Configuration

- Since Symfony 8.2, each component is configured at its own root key:
  `messenger:`, `cache:`, `mailer:`, `validation:`... not under `framework:` as
  in older versions.
- `config/reference.php` describes every option of the installed bundles, and
  `config/schema.json` is their JSON schema, which editors use and `lint:yaml`
  checks when `opis/json-schema` is installed. Both are regenerated when the
  container is rebuilt in debug mode. Read them instead of guessing an option.
- Prefer attributes to configuration files: `#[Route]`, `#[IsGranted]`,
  `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, `#[Autowire]`,
  `#[Target]`... Services are autowired and autoconfigured, so a service
  definition in YAML is the last resort.
- Map request data with `#[MapRequestPayload]` and `#[MapQueryString]` on the
  arguments of an action. These attributes deserialize and validate the data,
  unlike `json_decode()`.
- `.env` is committed and contains default values only. Secrets go in
  `.env.local`, which is ignored by git, or in the vault
  (`bin/console secrets:set`).

## Running the app

- The app runs in Docker Compose, driven by the `Makefile` (ADR 0002). Use the
  `make` targets, not the Symfony CLI. `make help` lists them.

  ```sh
  make run         # first run (images, TLS cert, vendors, database) then start
  make up          # start the containers
  make reset       # rebuild the dev database and load fixtures
  make reset-test  # rebuild the test database
  make test        # PHPUnit
  make e2e         # Playwright end-to-end tests, against the app after make reset
  make stan        # PHPStan
  make lint        # lint:container, lint:yaml, lint:twig, doctrine:schema:validate
  make cs          # fix code style (php-cs-fixer, twig-cs-fixer)
  make qa          # every check the CI runs
  make cli         # shell in the php container
  ```

- When no target exists, run the command in the container:

  ```sh
  docker compose exec -T php ./vendor/bin/phpunit tests/Unit/Domain/Model/ItemTest.php
  docker compose exec -T php ./vendor/bin/phpunit --filter testCannotBookUnavailableItem
  docker compose exec php bin/console <command>
  ```

- Schema changes go through `make:migration`, then
  `doctrine:migrations:migrate`.
- There's no need to clear the cache in dev: the kernel rebuilds what changed.
- When something fails, read `var/log/dev.log` and the profiler (`/_profiler`
  lists the last requests) before changing code.
- Makers (`bin/console make:*`) ask for missing arguments, and a
  non-interactive shell then waits forever. Pass all the arguments, with
  `--no-interaction`.

## Planning a task

These rules apply to every task planned in a worktree:

- Ask every question that the task needs before you write the plan.
- Make no architecture choice by yourself. Ask the user about each one: a new
  dependency, the shape of a route, how a page is rendered, a JavaScript
  pattern, whether to write an ADR...
- When the task is done, stop the containers (`make down`) and check that
  `docker compose ps` lists none.

## Tests

`symfony/test-pack` provides PHPUnit: run `php bin/phpunit`. Extend
`WebTestCase` to test HTTP requests and `KernelTestCase` to test services. These
helpers replace a lot of setup code:

- `$client->loginUser($user)` instead of submitting a login form;
- `MessengerAssertionsTrait`: a message sent to an async transport isn't handled
  during a test. Call `consumeQueuedMessages()` and check what the handler did,
  such as the email it sent, or the handler stays untested;
- `#[UseRecord]` to record HTTP exchanges once and replay them, instead of
  calling real APIs;
- `ClockSensitiveTrait::mockTime()` to control the time.

## Writing

These rules apply to comments, commit messages, docs and anything written for
the team:

- Write plain, factual English, because many readers aren't native speakers.
  Write one idea per sentence and use verbs in their everyday sense. Repeat the
  noun instead of using a pronoun that makes the reader look back.
- State facts, not how good they are. Avoid words like "robust", "seamless",
  "powerful" or "simply", exclamation marks and emoji.
- Start with what changes for the reader, then explain why. Don't repeat what
  the code or the diff already shows.
- Use commas, colons and parentheses, not em-dashes.
- A commit message says what changed in one line, plus a sentence or two when
  the reason isn't obvious.

## Code

- Write a comment only for what the code can't say, such as a reason, a
  reference to a spec or a non-obvious constraint. Don't narrate the code.
- Don't set an option to its default value. `config/reference.php` shows the
  defaults.
- Fix a bug by writing a test that reproduces it first.
- Keep the diff to what the task needs: no unrelated renames, reformatting or
  refactoring.

## When a package gets in the way

These rules apply to bugs, missing features, slow code paths and APIs that make
the app write boilerplate, in Symfony or in any other package:

- Before you write a workaround, check that the problem is real. Reproduce it in
  a few lines, compare the installed version with the latest release, and
  search the issues and pull requests of the project.
- For a performance issue, measure it first, with the profiler or a benchmark,
  and keep the numbers.
- Keep the workaround small. Link the workaround to the upstream issue or pull
  request in a comment, so that it can be removed after the fix is released.
- Offer to report it upstream. Draft the issue with the reproduction or the
  numbers, or a pull request with a test when the fix is clear. Ask before
  posting anything, since it is published under the name of the person you
  work for.
- Report security issues privately, as the security policy of the project says,
  never in a public issue. For Symfony, see
  https://symfony.com/doc/current/contributing/code/security.html.

## Look it up

Symfony's APIs change between versions, and what you remember may be outdated.
The application can tell what exists:

- `bin/console debug:autowiring <keyword>`: the services you can type-hint;
- `bin/console debug:autoconfiguration <keyword>`: the attributes and interfaces
  that make a class a command, a listener, a voter, a message handler...;
- `bin/console debug:config <root key>`: the configuration as resolved;
- `bin/console debug:router`, `debug:container --env-vars`, `debug:messenger`,
  `debug:event-dispatcher`...;
- `bin/console lint:container`, `lint:yaml config/`, `lint:twig templates/`: to
  catch errors before running;
- `vendor/symfony/<package>/CHANGELOG.md`: what each version added, deprecated
  or removed. Read the sections of the recent versions before you use a
  component;
- the source and the docblocks in `vendor/`;
- https://symfony.com/doc/current/, switched to the version of `composer.json`
  when it differs.
