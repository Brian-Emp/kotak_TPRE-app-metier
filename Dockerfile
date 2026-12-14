FROM php:8.3-fpm-bookworm AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
    && docker-php-ext-install intl pdo_mysql zip opcache \
    && rm -rf /var/lib/apt/lists/*

RUN echo 'date.timezone = Europe/Paris' > "$PHP_INI_DIR/conf.d/fuseau-horaire.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /srv/app

# dossier des journaux, monté sur un volume nommé : il en reprend le propriétaire à sa création
RUN mkdir -p var/log && chown -R www-data:www-data var


FROM php-base AS php

ENV APP_ENV=prod

COPY app/composer.json app/composer.lock app/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

COPY app/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && mkdir -p var \
    && chown -R www-data:www-data var

USER www-data


FROM caddy:2.10-alpine AS caddy

COPY Caddyfile /etc/caddy/Caddyfile
COPY --from=php /srv/app/public /srv/app/public
