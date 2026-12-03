# PHP image for the unit and contract suites, which run outside WordPress.
# The integration, smoke and end-to-end suites run inside the WordPress container,
# whose own PHP version is chosen by docker/wordpress/Dockerfile.
ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli-trixie

# mbstring and ctype are already present in the official php:8.3, 8.4 and 8.5 cli
# images, so only the coverage driver has to be added. pcov is installed on every
# supported version because the per-file coverage gate runs on all of them.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends git make python3 unzip \
    && pecl install pcov-1.0.12 \
    && docker-php-ext-enable pcov \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
