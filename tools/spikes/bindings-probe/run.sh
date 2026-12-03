#!/usr/bin/env bash
# Spike harness for JOOWP-80. Throwaway runner for the Block Bindings source measurement.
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
docker exec "$container" php -v
echo "wp_core_version=$("${compose[@]}" run --rm wpcli wp core version)"
echo "active_theme=$("${compose[@]}" run --rm wpcli wp theme list --status=active --field=name)"

docker exec "$container" rm -rf /var/www/html/wp-content/plugins/joos-bindings-probe
docker exec "$container" mkdir -p /var/www/html/wp-content/plugins/joos-bindings-probe
docker cp "$here/." "$container:/var/www/html/wp-content/plugins/joos-bindings-probe"
docker exec "$container" chmod -R a+rX /var/www/html/wp-content/plugins/joos-bindings-probe
enable_debug_log
"${compose[@]}" run --rm wpcli wp plugin deactivate joos-abilities-probe --quiet >/dev/null 2>&1 || true
"${compose[@]}" run --rm wpcli wp plugin activate joos-bindings-probe

publish_page() {
	local slug="$1"
	local title="$2"
	local file="$3"
	local existing
	existing="$("${compose[@]}" run --rm wpcli wp post list --post_type=page --name="$slug" --field=ID --format=ids)"
	existing="${existing//$'\r'/}"
	if [[ -n "${existing// /}" ]]; then
		# shellcheck disable=SC2086
		"${compose[@]}" run --rm wpcli wp post delete $existing --force >/dev/null
	fi
	local content
	content="$(cat "$file")"
	"${compose[@]}" run --rm wpcli wp post create \
		--post_type=page \
		--post_status=publish \
		--post_title="$title" \
		--post_name="$slug" \
		--post_content="$content" \
		--porcelain
}

echo "page_marker=$(publish_page joos-binding-marker 'JOOS binding marker' "$here/content-marker.html")"
echo "page_null=$(publish_page joos-binding-null 'JOOS binding null' "$here/content-null.html")"
echo "page_throw=$(publish_page joos-binding-throw 'JOOS binding throw' "$here/content-throw.html")"

fetch_front() {
	local slug="$1"
	docker exec -u www-data "$container" rm -f /var/www/html/wp-content/debug.log /var/www/html/wp-content/joos-bindings-probe-report.json
	local headers body
	headers="$(mktemp)"
	body="$(mktemp)"
	local since
	since="$(date -u +%Y-%m-%dT%H:%M:%S)"
	curl --silent --show-error --location --dump-header "$headers" --output "$body" \
		--write-out 'curl_http_code=%{http_code} curl_time_total=%{time_total} curl_url_effective=%{url_effective}\n' \
		"http://127.0.0.1:${WP_TEST_PORT}/${slug}/"
	echo "===== front ${slug} ====="
	echo "-- response headers --"
	grep -Ei '^(HTTP/|content-type:|location:)' "$headers" || true
	python3 - "$body" <<'PY'
import re
import sys
raw = open(sys.argv[1], encoding="utf-8", errors="replace").read()
print("body_bytes", len(raw.encode()))
for needle in ("JOOS_BINDING_MARKER", "JOOS_BINDING_THROW", "fallback-not-the-marker"):
    print(f"contains_{needle}", needle in raw)
paragraphs = re.findall(r"<p\b[^>]*>.*?</p>", raw, flags=re.I | re.S)
print("paragraph_count", len(paragraphs))
for paragraph in paragraphs:
    print("paragraph", paragraph.replace("\n", " ")[:1000])
if "JOOS_BINDING_MARKER" not in raw and "fallback-not-the-marker" not in raw:
    print("body_head", raw[:1500].replace("\n", " "))
PY
	echo "-- plugin report --"
	if docker exec "$container" test -f /var/www/html/wp-content/joos-bindings-probe-report.json; then
		docker exec "$container" cat /var/www/html/wp-content/joos-bindings-probe-report.json
	else
		echo "(no joos-bindings-probe-report.json)"
	fi
	echo "-- debug.log --"
	if docker exec "$container" test -f /var/www/html/wp-content/debug.log; then
		docker exec "$container" cat /var/www/html/wp-content/debug.log
	else
		echo "(no debug.log)"
	fi
	echo "-- container log since ${since} --"
	docker logs --since "$since" "$container" 2>&1 | tail -n 80 || true
	rm -f "$headers" "$body"
}

fetch_front joos-binding-marker
fetch_front joos-binding-null
fetch_front joos-binding-throw
