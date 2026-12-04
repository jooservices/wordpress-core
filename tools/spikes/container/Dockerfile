# Spike image for JOOWP-76. Not production.
#
# Copied from docker/php/Dockerfile on branch
# JOOWP-64-disposable-wordpress-tooling-and-fixture-builder (commit 177f4ab).
# That branch is not checked out here and none of its files are modified.
# The copy lives only under tools/spikes/container.
#
# PHP image for the unit and contract suites, which run outside WordPress.
# The integration, smoke and end-to-end suites run inside the WordPress container,
# whose own PHP version is chosen by docker/wordpress/Dockerfile.
ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli-trixie

# mbstring and ctype are already present in the official php:8.3, 8.4 and 8.5 cli
# images, so only the coverage driver has to be added. Xdebug is used rather than
# pcov because the coverage gate requires branch coverage, which needs path
# coverage, and pcov measures lines only. It stays off unless a run sets
# XDEBUG_MODE, so ordinary test runs keep full speed.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends git make python3 unzip \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && printf 'xdebug.mode=off\n' > /usr/local/etc/php/conf.d/zz-xdebug-mode.ini \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
