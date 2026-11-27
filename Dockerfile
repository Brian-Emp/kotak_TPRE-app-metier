FROM php:8.3-fpm-bookworm 

RUN apt-get update \
    #Install dep php - dates/nombres en français et zip
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
    && docker-php-ext-install intl pdo_mysql zip opcache \ 
    # clean
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /srv/app