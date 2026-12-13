# 0015. PHP configuration

- Status: Accepted
- Date: 2026-12-13

## Context

ADR 0002 puts the PHP ini files in `.infra/docker/`. The image had no
`php.ini`: PHP ran on its built-in defaults, in production too, with
`display_errors = 1`, `log_errors = 0` and `zend.assertions = 1`. The dev and
prod ini files repeated the same settings, and the photos of the inventory
sheets (ADR 0014) need uploads larger than the 2 MB default.

## Decision

- The image copies `php.ini-production` of the PHP image to `php.ini`
  (`Dockerfile`).
- Dev loads `php.ini-development` instead: `compose.override.yaml` sets
  `PHPRC` to that file for the `php` and `worker` services. The file comes
  from the PHP image, so the project keeps no copy of it.
- `.infra/docker/php/conf.d/app.ini` holds the settings of every environment.
  `symfony.prod.ini` and `symfony.dev.ini` hold only what differs. A setting
  is never repeated in two files.
- A file has no line for a value that `php.ini` or PHP already gives.
- `upload_max_filesize` and `post_max_size` are above what any form accepts.
  Each form limits its files with a validator, such as `Assert\Image(maxSize:
  '10M')` for the photos.

## Consequences

- Production logs the PHP errors and doesn't display them, and assertions are
  not compiled.
- A new setting goes in `app.ini`, unless it differs between dev and prod.
- The limit of an upload is read in the validator of its form. PHP refuses
  only a request larger than `post_max_size`, without a form error.
