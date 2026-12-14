ARG PHP_VERSION=8.5
ARG FRANKENPHP_VERSION=1.13
ARG DEBIAN_VERSION=trixie

FROM dunglas/frankenphp:${FRANKENPHP_VERSION}-php${PHP_VERSION}-${DEBIAN_VERSION} AS app

# The base image sets its own vendor, version, revision and creation date. The empty values hide them, and the CI
# gives the revision and the creation date of the Bosco build.
LABEL org.opencontainers.image.vendor="CDV Ardennes"
LABEL org.opencontainers.image.version=""
LABEL org.opencontainers.image.revision=""
LABEL org.opencontainers.image.created=""
LABEL org.opencontainers.image.title=Bosco
LABEL org.opencontainers.image.source=https://github.com/CDV-Ardennes/Bosco
LABEL org.opencontainers.image.url=https://github.com/CDV-Ardennes/Bosco
LABEL org.opencontainers.image.licenses=AGPL-3.0-or-later
LABEL org.opencontainers.image.description="An application for managing the equipment of associations: inventory, booking and availability."

SHELL ["/bin/bash", "-euxo", "pipefail", "-c"]

ARG EXTERNAL_USER_ID

RUN set -eux; \
    install-php-extensions \
          @composer \
          apcu \
          intl \
          mbstring \
          opcache \
          pcntl \
          pdo_pgsql \
          zip \
      ; \
    sync

# The image runs with the production php.ini. Dev loads php.ini-development instead, with PHPRC (compose.override.yaml).
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --chown=www-data:www-data .infra/docker/php/conf.d/app.ini /usr/local/etc/php/conf.d/app.ini
COPY --chown=www-data:www-data .infra/docker/php/conf.d/symfony.prod.ini /usr/local/etc/php/conf.d/symfony.ini
COPY --chown=www-data:www-data .infra/docker/php/Caddyfile /etc/caddy/Caddyfile
COPY --chown=www-data:www-data .infra/docker/php/docker-entrypoint /usr/local/bin/docker-entrypoint

RUN chmod a+x /usr/local/bin/docker-entrypoint

RUN set -eux; \
    sed -i -r s/"(www-data:x:)([[:digit:]]+):([[:digit:]]+):"/\\1${EXTERNAL_USER_ID}:${EXTERNAL_USER_ID}:/g /etc/passwd; \
    sed -i -r s/"(www-data:x:)([[:digit:]]+):"/\\1${EXTERNAL_USER_ID}:/g /etc/group; \
    mkdir -p /var/run/php /app/var /var/www /data /config; \
    chown -R www-data:www-data /usr/local/etc/php /var/run/php /var/www /app /app/var /data /config

USER www-data

ENV APP_ENV=prod
ENV APP_DEBUG=false

WORKDIR /app

COPY --chown=www-data:www-data composer.json composer.lock symfony.lock ./
RUN set -eux; \
    composer install --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress; \
    composer clear-cache

COPY --chown=www-data:www-data . ./

RUN set -eux; \
    mkdir -p var/cache var/log; \
    composer install --prefer-dist --no-dev --no-progress; \
    composer dump-autoload --optimize --no-dev --classmap-authoritative; \
    php bin/console asset-map:compile; \
    php bin/console cache:clear; \
    php bin/console cache:warmup -eprod; \
    chmod +x bin/console; \
    sync

EXPOSE 80
EXPOSE 443
EXPOSE 443/udp

ENTRYPOINT ["docker-entrypoint"]

CMD [ "frankenphp", "run", "--config", "/etc/caddy/Caddyfile" ]
