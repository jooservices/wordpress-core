#!/usr/bin/env bash
# Spike harness owned by JOOWP-76. Measurement only. Not the Core kernel.
# Compile the same service graph with one Symfony minor line and resolve it.
# Usage: ./compare-line.sh 6.4
# The constraint is "${LINE}.*" so 7.3 does not float up to 7.4.
set -euo pipefail

LINE="${1:?minor line, for example 6.4}"
cd "$(dirname "$0")"
ROOT="$(pwd)"
WORK="${ROOT}/.lines/${LINE}"
OUT="${ROOT}/results/line-${LINE}"
rm -rf "${WORK}"
mkdir -p "${WORK}/graph" "${OUT}"
cp "${ROOT}/graph/Graph.php" "${ROOT}/graph/container.php" "${WORK}/graph/"
cp "${ROOT}/compile.php" "${ROOT}/resolve.php" "${WORK}/"

cat > "${WORK}/composer.json" <<EOF
{
    "name": "joos/spike-container-line",
    "description": "JOOWP-76 measurement of Symfony ${LINE}. Not a shipped package.",
    "type": "project",
    "require": {
        "php": ">=8.3",
        "psr/container": "^2.0"
    },
    "require-dev": {
        "symfony/config": "${LINE}.*",
        "symfony/dependency-injection": "${LINE}.*"
    },
    "autoload": {
        "classmap": [
            "graph/Graph.php"
        ]
    },
    "config": {
        "sort-packages": true,
        "policy": {
            "advisories": {
                "block": false
            }
        }
    }
}
EOF

run_work() {
    local image="$1"
    shift
    docker run --rm \
        --user "$(id -u):$(id -g)" \
        -e COMPOSER_HOME=/tmp/composer-home \
        -e HOME=/tmp \
        -v "${WORK}:/app" \
        -w /app \
        "${image}" \
        "$@"
}

echo "installing Symfony ${LINE}.* on PHP 8.5"
run_work joos-core-php:8.5 composer update --no-interaction --no-ansi --no-progress --prefer-dist
run_work joos-core-php:8.5 composer show --locked --no-ansi > "${OUT}/composer-show.txt"

echo "compiling Symfony ${LINE} on PHP 8.5"
run_work joos-core-php:8.5 php compile.php > "${OUT}/compile-8.5.json"
cp "${WORK}/generated/JoosSpikeContainer.php" "${OUT}/JoosSpikeContainer.php"

for version in 8.3 8.4 8.5; do
    echo "resolve Symfony ${LINE} on PHP ${version}"
    run_work "joos-core-php:${version}" php resolve.php --runtime=full > "${OUT}/resolve-${version}-full.json"
    run_work "joos-core-php:${version}" php resolve.php --runtime=psr > "${OUT}/resolve-${version}-psr.json"
done

echo "line ${LINE} done"
