#!/usr/bin/env bash
# SPIKE — per-request boot cost (JOOWP-82 owns this harness).
#
# Measures the wall time of a request to a disposable WordPress site, first with
# no joos plugin active and then with a minimal plugin active (an autoloader plus
# one static method), so the per-request boot cost of an empty Core on a site
# without an object cache can be reported. Requires a stack already brought up by
# the SDK harness, e.g.:
#
#   cd /home/joos/Workspaces/JOOservices/projects/wordpress-sdk
#   WP_TEST_ENV_FILE=/path/to/env WP_TEST_PROJECT=joos-spike56 WP_TEST_PORT=18590 \
#     tools/test-wordpress up
#
# Then, from this directory:
#
#   WP_TEST_ENV_FILE=/path/to/env WP_TEST_PROJECT=joos-spike56 ./run.sh
#
# Env/args: URL (1st arg), REQUESTS (default 50), WARMUP (default 5).
set -Eeuo pipefail

SDK_DIR="${WP_TEST_SDK_DIR:-/home/joos/Workspaces/JOOservices/projects/wordpress-sdk}"
ENV_FILE="${WP_TEST_ENV_FILE:?set WP_TEST_ENV_FILE to the env file written by tools/test-wordpress up}"
PROJECT="${WP_TEST_PROJECT:-joos-spike56}"
HARNESS_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
PORT="$(grep '^WP_TEST_PORT=' "$ENV_FILE" | cut -d= -f2)"
URL="${1:-http://127.0.0.1:${PORT}/}"
REQUESTS="${REQUESTS:-50}"
WARMUP="${WARMUP:-5}"
PLUGIN_DIR="$HARNESS_DIR/joos-spike-boot"
PLUGIN_SLUG="joos-spike-boot"

compose() {
  docker compose --project-name "$PROJECT" --env-file "$ENV_FILE" -f "$SDK_DIR/compose.test.yaml" "$@"
}

wpcli() {
  compose run --rm -T wpcli wp "$@"
}

measure() {
  local label="$1"
  local i out
  for i in $(seq 1 "$WARMUP"); do curl -s -o /dev/null "$URL"; done
  out=""
  for i in $(seq 1 "$REQUESTS"); do
    out+="$(curl -s -o /dev/null -w '%{time_total}' "$URL")"$'\n'
  done
  printf '%s' "$out" | php -r '
    $v = array_map("floatval", file("php://stdin", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    sort($v); $n = count($v);
    $pct = function ($p) use ($v, $n) {
      $i = (int) ceil($p / 100 * $n) - 1;
      return $v[max(0, min($i, $n - 1))];
    };
    printf("n=%d median_ms=%.3f p95_ms=%.3f min_ms=%.3f max_ms=%.3f\n",
      $n, $pct(50) * 1000, $pct(95) * 1000, $v[0] * 1000, $v[$n - 1] * 1000);
  ' | sed "s/^/$label /"
}

install_plugin() {
  docker cp "$PLUGIN_DIR" "${PROJECT}-wordpress-1:/var/www/html/wp-content/plugins/$PLUGIN_SLUG"
  docker exec "${PROJECT}-wordpress-1" chown -R www-data:www-data "/var/www/html/wp-content/plugins/$PLUGIN_SLUG"
  docker exec "${PROJECT}-wordpress-1" chmod -R u+rwX,go+rX "/var/www/html/wp-content/plugins/$PLUGIN_SLUG"
  wpcli plugin activate "$PLUGIN_SLUG"
}

remove_plugin() {
  wpcli plugin deactivate "$PLUGIN_SLUG" 2>/dev/null || true
  docker exec "${PROJECT}-wordpress-1" rm -rf "/var/www/html/wp-content/plugins/$PLUGIN_SLUG"
}

echo "url=$URL requests=$REQUESTS warmup=$WARMUP"
echo "php=$(docker exec "${PROJECT}-wordpress-1" php -r 'echo PHP_VERSION;')"
echo "wordpress=$(wpcli core version)"
echo "object_cache=$(wpcli eval 'echo wp_using_ext_object_cache() ? "on" : "off";')"
echo

echo "--- baseline: no joos plugin active ---"
measure "baseline"

echo
echo "--- plugin active: $PLUGIN_SLUG (autoloader + one static method) ---"
install_plugin
measure "plugin"

echo
remove_plugin
wpcli plugin list 2>/dev/null | grep -q "$PLUGIN_SLUG" && echo "WARNING: plugin still listed" || echo "plugin removed, site restored"
