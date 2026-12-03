FROM wordpress:php8.5-apache@sha256:d06359ad3dd77b89e3f49f4ab633222b5367a81d63d4bdf02013b94442147674

ARG WORDPRESS_VERSION
ARG WORDPRESS_SHA256

RUN set -eux; \
    test -n "$WORDPRESS_VERSION"; \
    test -n "$WORDPRESS_SHA256"; \
    curl -4 --fail --location --silent --show-error \
      "https://wordpress.org/wordpress-${WORDPRESS_VERSION}.tar.gz" \
      --output /tmp/wordpress.tar.gz; \
    echo "$WORDPRESS_SHA256  /tmp/wordpress.tar.gz" | sha256sum --check; \
    cp /usr/src/wordpress/wp-config-docker.php /tmp/wp-config-docker.php; \
    cp /usr/src/wordpress/.htaccess /tmp/wordpress.htaccess; \
    rm -rf /usr/src/wordpress; \
    tar -xzf /tmp/wordpress.tar.gz -C /usr/src; \
    cp /tmp/wp-config-docker.php /usr/src/wordpress/wp-config-docker.php; \
    cp /tmp/wordpress.htaccess /usr/src/wordpress/.htaccess; \
    chown -R www-data:www-data /usr/src/wordpress; \
    rm /tmp/wordpress.tar.gz /tmp/wp-config-docker.php /tmp/wordpress.htaccess
