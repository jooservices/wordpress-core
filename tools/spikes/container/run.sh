#!/usr/bin/env bash
# Spike harness owned by JOOWP-76. Measurement only. Not the Core kernel.
# Compiles the container on PHP 8.5 and resolves it on PHP 8.3, 8.4 and 8.5.
set -euo pipefail

cd "$(dirname "$0")"
ROOT="$(pwd)"
SAMPLES="${SAMPLES:-20}"
RESULTS="${ROOT}/results"
mkdir -p "${RESULTS}" "${ROOT}/generated"

run_in() {
    local image="$1"
    shift
    docker run --rm \
        --user "$(id -u):$(id -g)" \
        -e COMPOSER_HOME=/tmp/composer-home \
        -e HOME=/tmp \
        -v "${ROOT}:/app" \
        -w /app \
        "${image}" \
        "$@"
}

echo "installing dependencies on joos-core-php:8.5"
run_in joos-core-php:8.5 composer update --no-interaction --no-ansi --no-progress --prefer-dist

echo "compiling ${SAMPLES} times on PHP 8.5"
run_in joos-core-php:8.5 bash -c "set -euo pipefail; for i in \$(seq 1 ${SAMPLES}); do php compile.php; done" > "${RESULTS}/compile-8.5.jsonl"

for version in 8.3 8.4 8.5; do
    echo "php -v on ${version}"
    {
        docker image inspect --format '{{.Id}}' "joos-core-php:${version}"
        run_in "joos-core-php:${version}" php -v
        run_in "joos-core-php:${version}" php -r 'echo "xdebug.mode=".var_export(ini_get("xdebug.mode"), true)."\nopcache.enable_cli=".var_export(ini_get("opcache.enable_cli"), true)."\n";'
    } > "${RESULTS}/php-${version}.txt"
done

echo "psr/container-only runtime (composer install --no-dev into runtime-psr)"
rm -rf "${ROOT}/runtime-psr"
mkdir -p "${ROOT}/runtime-psr/graph" "${ROOT}/runtime-psr/generated"
cp "${ROOT}/composer.json" "${ROOT}/composer.lock" "${ROOT}/resolve.php" "${ROOT}/runtime-psr/"
cp "${ROOT}/graph/Graph.php" "${ROOT}/runtime-psr/graph/Graph.php"
cp "${ROOT}/generated/JoosSpikeContainer.php" "${ROOT}/runtime-psr/generated/JoosSpikeContainer.php"
docker run --rm \
    --user "$(id -u):$(id -g)" \
    -e COMPOSER_HOME=/tmp/composer-home \
    -e HOME=/tmp \
    -v "${ROOT}/runtime-psr:/app" \
    -w /app \
    joos-core-php:8.5 \
    composer install --no-interaction --no-ansi --no-progress --prefer-dist --no-dev
docker run --rm \
    --user "$(id -u):$(id -g)" \
    -v "${ROOT}/runtime-psr:/app" \
    -w /app \
    joos-core-php:8.5 \
    composer show --locked --no-ansi > "${RESULTS}/runtime-psr-composer-show.txt" || true

for version in 8.3 8.4 8.5; do
    echo "resolve psr runtime once on PHP ${version}"
    docker run --rm \
        --user "$(id -u):$(id -g)" \
        -v "${ROOT}/runtime-psr:/app" \
        -w /app \
        "joos-core-php:${version}" \
        php resolve.php --runtime=psr > "${RESULTS}/resolve-${version}-psr.json"
done

for version in 8.3 8.4 8.5; do
    echo "resolve full runtime ${SAMPLES} times on PHP ${version}"
    run_in "joos-core-php:${version}" bash -c "set -euo pipefail; for i in \$(seq 1 ${SAMPLES}); do php resolve.php --runtime=full; done" > "${RESULTS}/resolve-${version}-full.jsonl"
done

echo "done"
