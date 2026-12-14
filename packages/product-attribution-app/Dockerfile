# syntax=docker/dockerfile:1

# Product attribution's image (ADR 0016, ADR 0020): one image for every process of Product attribution, chosen by the
# command a container starts.
# Built from the root of the repository, which holds the packages the app requires through `path` repositories:
#   docker build -f packages/product-attribution-app/Dockerfile -t archim-product-attribution-app .
#
# - no command: the HTTP API, FrankenPHP in classic mode (a fresh PHP state per request) on port 8080;
# - bin/console doctrine:migrations:migrate --no-interaction, then
#   bin/console ecotone:migration:database:setup --initialize=true, then
#   bin/console archim:security:publish-catalogues: before the processes of a new version start;
# - bin/console ecotone:run <consumer>: product_attribution, product_attribution.party_events,
#   product_attribution.product_events, archim.public_events, archim.republication, security.access_events,
#   security.catalogues.

FROM dunglas/frankenphp:1-php8.5-alpine AS base

# the extensions Product attribution's packages declare or need beyond those of the image (sodium, openssl, mbstring,
# filter)
RUN install-php-extensions amqp bcmath gmp opcache pdo_pgsql \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY packages/product-attribution-app/docker/php.ini $PHP_INI_DIR/conf.d/zz-archim.ini

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    SERVER_NAME=:8080

WORKDIR /app

FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY packages /src/packages
WORKDIR /src/packages/product-attribution-app
RUN composer install --no-dev --no-interaction --no-progress --classmap-authoritative \
 && rm -rf vendor/archim/*/tests vendor/archim/*/features \
 && APP_SECRET=build DATABASE_URL=pgsql://build@localhost/build AMQP_DSN=amqp://localhost bin/console cache:warmup

FROM base

COPY --from=build --chown=www-data:www-data /src/packages/product-attribution-app/bin /app/bin
COPY --from=build --chown=www-data:www-data /src/packages/product-attribution-app/config /app/config
COPY --from=build --chown=www-data:www-data /src/packages/product-attribution-app/public /app/public
COPY --from=build --chown=www-data:www-data /src/packages/product-attribution-app/src /app/src
COPY --from=build --chown=www-data:www-data /src/packages/product-attribution-app/var /app/var
COPY --from=build --chown=www-data:www-data /src/packages/product-attribution-app/vendor /app/vendor
COPY --from=build --chown=www-data:www-data /src/packages/product-attribution-app/composer.json /app/composer.json
RUN chown -R www-data:www-data /config/caddy /data/caddy

USER www-data
EXPOSE 8080
HEALTHCHECK --interval=5s --timeout=3s --start-period=10s CMD wget -q -O /dev/null http://127.0.0.1:8080/health || exit 1
