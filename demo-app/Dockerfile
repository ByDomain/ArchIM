# syntax=docker/dockerfile:1

# The demo's image (ADR 0019): the backend for frontend on FrankenPHP, built from the root of the repository:
#   docker build -f demo-app/Dockerfile -t archim-demo-app .
# It requires no package of the repository: it calls the modules over their HTTP APIs only.

FROM dunglas/frankenphp:1-php8.5-alpine AS base

RUN install-php-extensions opcache \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY demo-app/docker/php.ini $PHP_INI_DIR/conf.d/zz-archim.ini

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    SERVER_NAME=:8080

WORKDIR /app

FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY demo-app /src/demo-app
WORKDIR /src/demo-app
RUN composer install --no-dev --no-interaction --no-progress --classmap-authoritative \
 && APP_SECRET=build DEMO_DISCOVERY=http://build DEMO_CLIENT_SECRET=build DEMO_ACCESS_URL=http://build DEMO_PARTY_URL=http://build DEMO_PRODUCT_URL=http://build DEMO_CATALOG_URL=http://build DEMO_CRM_URL=http://build bin/console cache:warmup

FROM base

COPY --from=build --chown=www-data:www-data /src/demo-app/bin /app/bin
COPY --from=build --chown=www-data:www-data /src/demo-app/config /app/config
COPY --from=build --chown=www-data:www-data /src/demo-app/public /app/public
COPY --from=build --chown=www-data:www-data /src/demo-app/src /app/src
COPY --from=build --chown=www-data:www-data /src/demo-app/templates /app/templates
COPY --from=build --chown=www-data:www-data /src/demo-app/var /app/var
COPY --from=build --chown=www-data:www-data /src/demo-app/vendor /app/vendor
COPY --from=build --chown=www-data:www-data /src/demo-app/composer.json /app/composer.json
RUN chown -R www-data:www-data /config/caddy /data/caddy

USER www-data
EXPOSE 8080
HEALTHCHECK --interval=5s --timeout=3s --start-period=10s CMD wget -q -O /dev/null http://127.0.0.1:8080/health || exit 1
