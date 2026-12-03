#!/usr/bin/env bash
# SPIKE — lease claim race (JOOWP-82 owns this harness).
#
# Runs run.php inside the WordPress SDK wpcli container so it reaches the
# disposable MariaDB (service name "db") without a host port mapping. Requires a
# stack already brought up by the SDK harness, e.g.:
#
#   cd /home/joos/Workspaces/JOOservices/projects/wordpress-sdk
#   WP_TEST_ENV_FILE=/path/to/env WP_TEST_PROJECT=joos-spike56 WP_TEST_PORT=18590 \
#     tools/test-wordpress up
#
# Then, from this directory:
#
#   WP_TEST_ENV_FILE=/path/to/env WP_TEST_PROJECT=joos-spike56 \
#     ./run.sh --rows=5000 --workers=6 --batch=10
set -Eeuo pipefail

SDK_DIR="${WP_TEST_SDK_DIR:-/home/joos/Workspaces/JOOservices/projects/wordpress-sdk}"
ENV_FILE="${WP_TEST_ENV_FILE:?set WP_TEST_ENV_FILE to the env file written by tools/test-wordpress up}"
PROJECT="${WP_TEST_PROJECT:-joos-spike56}"
HARNESS_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"

exec docker compose \
  --project-name "$PROJECT" \
  --env-file "$ENV_FILE" \
  -f "$SDK_DIR/compose.test.yaml" \
  run --rm -T \
  -v "$HARNESS_DIR:/spike:ro" \
  -w /spike \
  wpcli php /spike/run.php "$@"
