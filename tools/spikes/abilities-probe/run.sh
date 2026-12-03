#!/usr/bin/env bash
# Spike harness for JOOWP-80. Throwaway runner for the bulk ability registration measurement.
# Requires a site already started by the SDK tools/test-wordpress harness.
# Required environment: WP_TEST_ENV_FILE (path of that site's env file, outside the SDK repo).
set -Eeuo pipefail

: "${WP_TEST_ENV_FILE:?Set WP_TEST_ENV_FILE to the disposable site env file}"

sdk_root=/home/joos/Workspaces/JOOservices/projects/wordpress-sdk
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"

set -a
# shellcheck disable=SC1090
source "$WP_TEST_ENV_FILE"
set +a

compose=(docker compose --project-name "$WP_TEST_PROJECT" --env-file "$WP_TEST_ENV_FILE" -f "$sdk_root/compose.test.yaml")
cd "$sdk_root"
container="$("${compose[@]}" ps -q wordpress)"

enable_debug_log() {
	docker exec -i -u root "$container" php <<'PHP'
<?php
$path = '/var/www/html/wp-config.php';
$src = file_get_contents($path);
if (str_contains($src, "define( 'WP_DEBUG', true );")) {
    echo "wp_debug_already_set\n";
    exit(0);
}
$replacement = "define( 'WP_DEBUG', true );\ndefine( 'WP_DEBUG_LOG', true );\ndefine( 'WP_DEBUG_DISPLAY', false );";
$count = 0;
$src = preg_replace("/define\\(\\s*'WP_DEBUG'\\s*,.*?\\);/", $replacement, $src, 1, $count);
if ($count !== 1) {
    fwrite(STDERR, "WP_DEBUG define was not replaced\n");
    exit(1);
}
file_put_contents($path, $src);
echo "wp_debug_defines_written\n";
PHP
}

echo "image=$(docker inspect --format '{{.Config.Image}}' "$container")"
echo "image_id=$(docker inspect --format '{{.Image}}' "$container")"
echo "php_cli=$(docker exec "$container" php -r 'echo PHP_VERSION;')"
echo "php_sapi_binary=$(docker exec "$container" php -r 'echo PHP_SAPI;')"
docker exec "$container" php -v
echo "wp_core_version=$("${compose[@]}" run --rm wpcli wp core version)"

docker exec "$container" rm -rf /var/www/html/wp-content/plugins/joos-abilities-probe
docker exec "$container" mkdir -p /var/www/html/wp-content/plugins/joos-abilities-probe
docker cp "$here/." "$container:/var/www/html/wp-content/plugins/joos-abilities-probe"
docker exec "$container" chmod -R a+rX /var/www/html/wp-content/plugins/joos-abilities-probe
enable_debug_log
"${compose[@]}" run --rm wpcli wp plugin deactivate joos-bindings-probe --quiet >/dev/null 2>&1 || true
"${compose[@]}" run --rm wpcli wp plugin activate joos-abilities-probe

measure() {
	local label="$1"
	docker exec -u www-data "$container" rm -f \
		/var/www/html/wp-content/debug.log \
		/var/www/html/wp-content/joos-abilities-probe-report.json
	local headers body
	headers="$(mktemp)"
	body="$(mktemp)"
	curl --silent --show-error --dump-header "$headers" --output "$body" \
		--user "${WP_TEST_ADMIN_USER}:${WP_TEST_APP_PASSWORD}" \
		--write-out 'curl_http_code=%{http_code} curl_time_total=%{time_total}\n' \
		"http://127.0.0.1:${WP_TEST_PORT}/wp-json/wp-abilities/v1/abilities?per_page=100"
	echo "===== ${label} ====="
	echo "-- response headers --"
	grep -Ei '^(HTTP/|x-wp-|content-type:)' "$headers" || true
	python3 - "$body" <<'PY'
import json
import sys
raw = open(sys.argv[1], encoding="utf-8").read()
try:
    data = json.loads(raw)
except json.JSONDecodeError:
    print("body_not_json")
    print(raw[:2000])
    raise SystemExit(0)
print("body_type", type(data).__name__)
if isinstance(data, list):
    names = [item.get("name") for item in data]
    joos = [name for name in names if isinstance(name, str) and name.startswith("joos/")]
    print("body_len", len(data))
    print("joos_count", len(joos))
    print("names", json.dumps(names))
else:
    print(raw[:2000])
PY
	echo "-- plugin report --"
	if docker exec "$container" test -f /var/www/html/wp-content/joos-abilities-probe-report.json; then
		docker exec "$container" cat /var/www/html/wp-content/joos-abilities-probe-report.json
	else
		echo "(no joos-abilities-probe-report.json)"
	fi
	echo "-- debug.log --"
	if docker exec "$container" test -f /var/www/html/wp-content/debug.log; then
		docker exec "$container" cat /var/www/html/wp-content/debug.log
	else
		echo "(no debug.log)"
	fi
	rm -f "$headers" "$body"
}

"${compose[@]}" run --rm wpcli wp option update joos_abilities_probe_show_in_rest 1
measure "show_in_rest=1 sample 1"
measure "show_in_rest=1 sample 2"
measure "show_in_rest=1 sample 3"
"${compose[@]}" run --rm wpcli wp option update joos_abilities_probe_show_in_rest 0
measure "show_in_rest=0 sample 1"
