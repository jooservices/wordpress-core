ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli-trixie
ARG PHP_VERSION

RUN apt-get update \
    && apt-get install --yes --no-install-recommends git make python3 unzip libonig-dev \
    && if [ "$PHP_VERSION" = '8.5' ] || [ "${PHP_VERSION#8.5.}" != "$PHP_VERSION" ]; then \
         pecl install pcov-1.0.12 && docker-php-ext-enable pcov; \
       else \
         docker-php-ext-install mbstring; \
       fi \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
