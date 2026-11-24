FROM php:8.5-cli-alpine

RUN apk add --no-cache git unzip icu-libs libpq rabbitmq-c \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev rabbitmq-c-dev linux-headers \
 && docker-php-ext-install -j"$(nproc)" bcmath intl pdo_pgsql sockets \
 && pecl install amqp pcov \
 && docker-php-ext-enable amqp pcov \
 && apk del .build-deps \
 && echo "date.timezone=UTC" > /usr/local/etc/php/conf.d/timezone.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
