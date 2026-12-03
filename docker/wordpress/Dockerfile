# WordPress fixture image for one reviewed maintenance release, on a chosen PHP version.
#
# Core runs inside WordPress, so the PHP version that matters is this container's.
# Combined tags such as wordpress:7.0.9-php8.3-apache do not exist, so the release
# tarball is unpacked onto the official image of the wanted PHP version and verified
# twice: against the checksum this repository pins, and against the checksum
# wordpress.org publishes next to the tarball.
ARG BASE_IMAGE=wordpress:php8.5-apache
FROM ${BASE_IMAGE}

ARG WORDPRESS_VERSION
ARG WORDPRESS_SHA256
ARG WORDPRESS_SHA1

RUN set -eux; \
    test -n "$WORDPRESS_VERSION"; \
    test -n "$WORDPRESS_SHA256"; \
    test -n "$WORDPRESS_SHA1"; \
    curl -4 --fail --location --silent --show-error \
      "https://wordpress.org/wordpress-${WORDPRESS_VERSION}.tar.gz" \
      --output /tmp/wordpress.tar.gz; \
    echo "$WORDPRESS_SHA256  /tmp/wordpress.tar.gz" | sha256sum --check; \
    echo "$WORDPRESS_SHA1  /tmp/wordpress.tar.gz" | sha1sum --check; \
    cp /usr/src/wordpress/wp-config-docker.php /tmp/wp-config-docker.php; \
    cp /usr/src/wordpress/.htaccess /tmp/wordpress.htaccess; \
    rm -rf /usr/src/wordpress; \
    tar -xzf /tmp/wordpress.tar.gz -C /usr/src; \
    cp /tmp/wp-config-docker.php /usr/src/wordpress/wp-config-docker.php; \
    cp /tmp/wordpress.htaccess /usr/src/wordpress/.htaccess; \
    chown -R www-data:www-data /usr/src/wordpress; \
    rm /tmp/wordpress.tar.gz /tmp/wp-config-docker.php /tmp/wordpress.htaccess
