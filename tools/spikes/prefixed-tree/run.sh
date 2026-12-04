#!/usr/bin/env bash
# Spike harness for JOOWP-78.
#
# Builds the prefixed tree, installs it on a disposable WordPress site next to the
# pinned WooCommerce and Yoast releases, loads the front page and two admin screens
# with WP_DEBUG and WP_DEBUG_DISPLAY, and resolves one capability in that site.
#
# Usage, from the repository root:
#   tools/spikes/prefixed-tree/run.sh
#
# Requires composer install. Uses tools/test-wordpress without modifying it.
# The site environment is /tmp/joowp-78-prefixed-tree.env, not .env.test.
set -Eeuo pipefail

HERE="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
ROOT="$(cd -- "$HERE/../../.." && pwd -P)"
ENV_FILE=/tmp/joowp-78-prefixed-tree.env
PROJECT=joowp78-prefixed
WORKDIR="$(mktemp -d /tmp/joowp78-prefixed-XXXXXX)"
cd "$ROOT"

# shellcheck disable=SC1091
set -a
source "$HERE/pins.env"
set +a

die() { echo "spike: $*" >&2; exit 1; }
[[ -f vendor/bin/php-scoper ]] || die 'vendor/bin/php-scoper is missing; run composer install first.'

cleanup() {
  local status=$?
  if [[ "$status" -eq 0 && -f "$ENV_FILE" ]]; then
    WP_TEST_ENV_FILE="$ENV_FILE" "$ROOT/tools/test-wordpress" down >/dev/null 2>&1 || true
    rm -rf "$WORKDIR"
  else
    echo "spike: left the site and $WORKDIR in place after exit $status" >&2
  fi
}
trap cleanup EXIT

echo "spike: scanner self-test"
php "$HERE/scanner-self-test.php"

echo "spike: prefixing the vendor tree"
php "$ROOT/tools/vendor-prefix"
prefixed_files="$(find "$ROOT/build/vendor-prefixed" -type f | wc -l | tr -d '[:space:]')"

if [[ -f "$ENV_FILE" ]]; then
  WP_TEST_ENV_FILE="$ENV_FILE" "$ROOT/tools/test-wordpress" down
fi

export WP_TEST_ENV_FILE="$ENV_FILE"
export WP_TEST_PROJECT="$PROJECT"
export WP_TEST_PORT=auto
export WP_TEST_WORDPRESS_IMAGE="$WP_IMAGE"

echo "spike: starting $WP_IMAGE"
"$ROOT/tools/test-wordpress" up

set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

compose() {
  docker compose --project-name "$WP_TEST_PROJECT" --env-file "$ENV_FILE" -f "$ROOT/compose.test.yaml" "$@"
}

CONTAINER="$(compose ps -q wordpress | head -n 1 | tr -d '[:space:]')"
[[ "$CONTAINER" =~ ^[a-f0-9]+$ ]] || die 'the WordPress container is not running.'

site_php() {
  docker exec -i -u www-data -e JOOS_SITE_PORT="$WP_TEST_PORT" "$CONTAINER" \
    php -d memory_limit=512M -d display_errors=1 -d error_reporting=E_ALL "$@"
}

echo "spike: copying the harness into the site"
docker exec "$CONTAINER" rm -rf /tmp/joos-spike
docker exec "$CONTAINER" mkdir -p /tmp/joos-spike
docker cp "$HERE/." "$CONTAINER:/tmp/joos-spike"
docker exec "$CONTAINER" chmod -R a+rX /tmp/joos-spike

echo "spike: enabling WP_DEBUG and WP_DEBUG_DISPLAY"
docker exec "$CONTAINER" php /tmp/joos-spike/enable-debug.php
docker exec "$CONTAINER" apachectl graceful
sleep 2

install_plugin() {
  local slug="$1" version="$2" main="$3"
  local url="https://downloads.wordpress.org/plugin/${slug}.${version}.zip"
  echo "spike: installing $slug $version from the site container"
  local installed
  installed="$(site_php /tmp/joos-spike/install-plugin.php "$url" /var/www/html/wp-content/plugins "$main" | tail -n 1 | tr -d '[:space:]')"
  [[ "$installed" == "$version" ]] || die "$slug header is '$installed', pin is $version"
}

activate_plugin() {
  local plugin="$1"
  local file="${plugin//\//-}"
  echo "spike: activating $plugin"
  set +e
  local output status state_output state_status
  output="$(site_php /tmp/joos-spike/activate.php "$plugin" 2>&1)"
  status=$?
  state_output="$(site_php /tmp/joos-spike/plugin-state.php "$plugin" 2>&1)"
  state_status=$?
  set -e
  {
    printf 'activate_exit=%s\n' "$status"
    printf '%s\n' "$output"
    printf 'state_exit=%s\n' "$state_status"
    printf '%s\n' "$state_output"
  } > "$WORKDIR/activate-${file}.log"
  if [[ "$state_status" -ne 0 ]]; then
    echo "spike: $plugin did not activate (installer exit $status)" >&2
    printf '%s\n' "$output" >&2
    printf '%s\n' "$state_output" >&2
    exit 1
  fi
}

install_plugin woocommerce "$WOOCOMMERCE_VERSION" woocommerce/woocommerce.php
install_plugin "$YOAST_SLUG" "$YOAST_VERSION" wordpress-seo/wp-seo.php
docker exec "$CONTAINER" chmod -R a+rX /var/www/html/wp-content/plugins/woocommerce /var/www/html/wp-content/plugins/wordpress-seo
activate_plugin woocommerce/woocommerce.php
activate_plugin wordpress-seo/wp-seo.php

echo "spike: installing the HTTP boot probe"
docker exec "$CONTAINER" mkdir -p /var/www/html/wp-content/mu-plugins
docker cp "$HERE/mu-plugin.php" "$CONTAINER:/var/www/html/wp-content/mu-plugins/joos-prefixed-boot-probe.php"
docker exec "$CONTAINER" chmod a+r /var/www/html/wp-content/mu-plugins/joos-prefixed-boot-probe.php

echo "spike: signing in the admin"
site_php /tmp/joos-spike/cookies.php
docker cp "$CONTAINER:/tmp/joos-prefixed-cookie" "$WORKDIR/cookie.txt"

mkdir -p "$WORKDIR/pages"

fetch_page() {
  local phase="$1" id="$2" path="$3" auth="$4"
  local url="http://127.0.0.1:${WP_TEST_PORT}${path}"
  local dir="$WORKDIR/fetch-${phase}-${id}"
  mkdir -p "$dir"
  echo "spike: $phase $id $url"
  docker exec -u www-data "$CONTAINER" rm -f /var/www/html/wp-content/debug.log /tmp/joos-prefixed-http-boot
  local -a cookie_args=()
  if [[ "$auth" == 1 ]]; then
    cookie_args=(--cookie "$(<"$WORKDIR/cookie.txt")")
  fi
  curl --silent --show-error --location --max-redirs 10 --max-time 180 \
    --dump-header "$dir/headers" --output "$dir/body" \
    "${cookie_args[@]}" \
    --write-out '%{http_code}\n%{url_effective}\n' \
    "$url" > "$dir/status"
  local present=0
  if docker exec "$CONTAINER" test -f /var/www/html/wp-content/debug.log; then
    docker cp "$CONTAINER:/var/www/html/wp-content/debug.log" "$dir/debug.log"
    present=1
  else
    : > "$dir/debug.log"
  fi
  if ! docker cp "$CONTAINER:/tmp/joos-prefixed-http-boot" "$dir/boot.json"; then
    : > "$dir/boot.json"
  fi
  php "$HERE/capture-page.php" "$id" "$url" "$auth" \
    "$dir/body" "$dir/headers" "$dir/status" "$dir/debug.log" "$present" "$dir/boot.json" \
    "$WORKDIR/pages/${phase}-${id}.json"
}

load_pages() {
  local phase="$1"
  fetch_page "$phase" front / 0
  fetch_page "$phase" admin-dashboard /wp-admin/index.php 1
  fetch_page "$phase" admin-plugins /wp-admin/plugins.php 1
}

load_pages baseline

echo "spike: installing the prefixed tree"
plugin_dir=/var/www/html/wp-content/plugins/jooservices-core
docker exec "$CONTAINER" rm -rf "$plugin_dir"
docker exec "$CONTAINER" mkdir -p "$plugin_dir"
docker cp "$ROOT/build/vendor-prefixed/." "$CONTAINER:$plugin_dir"
php "$HERE/prepare-bootstrap.php" "$ROOT/jooservices-core.php" "$WORKDIR/jooservices-core.php"
docker cp "$WORKDIR/jooservices-core.php" "$CONTAINER:$plugin_dir/jooservices-core.php"
docker exec "$CONTAINER" chown -R www-data:www-data "$plugin_dir"
docker exec "$CONTAINER" chmod -R a+rX "$plugin_dir"
activate_plugin jooservices-core/jooservices-core.php

load_pages core

echo "spike: resolving a capability inside the site"
docker exec -u www-data "$CONTAINER" rm -f /tmp/joos-prefixed-probe.json
site_php /tmp/joos-spike/probe.php /tmp/joos-spike/schemas /tmp/joos-prefixed-probe.json
docker cp "$CONTAINER:/tmp/joos-prefixed-probe.json" "$WORKDIR/probe.json"

running_image="$(docker inspect --format '{{.Config.Image}}' "$CONTAINER")"
image_id="$(docker inspect --format '{{.Image}}' "$CONTAINER")"
php_cli="$(docker exec "$CONTAINER" php -r 'echo PHP_VERSION;')"
wpcli_php="$(compose run --rm -T wpcli php -r 'echo PHP_VERSION;' | tr -d '[:space:]')"
wpcli_image="$(awk '/^  wpcli:$/{found=1} found && /^    image:/{print $2; exit}' "$ROOT/compose.test.yaml")"
[[ "$running_image" == "$WP_IMAGE" ]] || die "site image is $running_image, pin is $WP_IMAGE"

php "$HERE/write-meta.php" "$WORKDIR/meta.json" \
  "$running_image" "$image_id" "$wpcli_php" "$wpcli_image" "$php_cli" "$prefixed_files"

mkdir -p "$HERE/results"
php "$HERE/assemble-report.php" "$WORKDIR" "$HERE/results/report.json"
php "$HERE/render-evidence.php" "$HERE/results/report.json" "$ROOT/docs/evidence/prefixed-tree-woocommerce-yoast.md"
php "$HERE/assert-report.php" "$HERE/results/report.json"
echo "spike: recorded docs/evidence/prefixed-tree-woocommerce-yoast.md"
