# Test infrastructure

Core is tested against a real, disposable WordPress. The harness is copied from the
SDK so the two packages ship separately and share no code at runtime.

## What it starts

| Service     | Image                           | Notes                                                  |
|-------------|---------------------------------|--------------------------------------------------------|
| `db`        | `mariadb:11.4`                  | Database `joos_core_test`; ready when `innodb_initialized` passes |
| `wordpress` | `wordpress:php8.5-apache` (default) | Installed and configured by WP-CLI                 |
| `wpcli`     | `wordpress:cli-php8.5`          | Compose profile `tools`; run on demand, not left running |

Compose project: `joos-core-test`. Volumes `db_data` and `wordpress_data` are named and
isolated per project; `down` removes them.

## Ports

Only the site is published: `127.0.0.1:18486` (override with `WP_TEST_PORT`). The SDK uses
18485, and `tools/build-wordpress-fixture` verifies on 18490 (`WP_FIXTURE_PORT`). The
database has no published port. Nothing binds to a public interface.

## Run it

```bash
tools/test-wordpress up        # start, wait (WP_TEST_READY_TIMEOUT, default 120 s), install, write .env.test
tools/test-wordpress version   # WordPress version of the running site
tools/test-wordpress down      # remove containers, volumes and .env.test
```

`up` prints the WordPress version, the HTTP status of the site root and the site URL.
Set `WP_TEST_EXPECT_VERSION` to make `up` fail when the site reports another version.

Generated passwords live only in the ignored `.env.test`; `.env.test.example` documents
every variable with placeholders.

## Fixture images per maintenance release

```bash
tools/build-wordpress-fixture 7.1.5   # official image
tools/build-wordpress-fixture 7.0.9   # joos-core-wordpress:7.0.9, checksum verified
tools/build-wordpress-fixture 6.9.12  # joos-core-wordpress:6.9.12, checksum verified
```

The tool then starts a throw-away site from the image and fails unless it reports exactly
the requested version. Use the image with
`WP_TEST_WORDPRESS_IMAGE=joos-core-wordpress:7.0.9 tools/test-wordpress up`.

## PHP matrix image

`docker/php/Dockerfile` takes `PHP_VERSION` (8.3, 8.4 or 8.5):

```bash
docker build --build-arg PHP_VERSION=8.3 -f docker/php/Dockerfile -t joos-core-php:8.3 .
```

## PHP version of the fixture

Core runs inside WordPress, so the PHP version that matters is the WordPress container's,
not a separate CLI container. `tools/build-wordpress-fixture <version> [php-version]` builds
`joos-core-wordpress:<version>-php<x.y>` by unpacking the release tarball onto
`wordpress:php<x.y>-apache`, because combined tags such as `wordpress:7.0.9-php8.3-apache`
do not exist on Docker Hub (checked 2026-12-04: HTTP 404, while `wordpress:php8.3-apache`,
`php8.4-apache`, `php8.5-apache` and `wordpress:7.1.5-php8.5-apache` all return HTTP 200).
The only combination that needs no build is 7.1.5 on PHP 8.5, which the official image already is.

`docker/php/Dockerfile` is for the unit and contract suites, which run outside WordPress;
it installs pcov on every supported version so the per-file coverage gate can run on each.

## Tarball verification

Every built fixture checks the downloaded tarball twice: against the sha256 pinned in
`tools/build-wordpress-fixture` and against the sha1 wordpress.org publishes at
`https://wordpress.org/wordpress-<version>.tar.gz.sha1`. Both checksums for 7.1.5, 7.0.9 and
6.9.12 were produced on 2026-12-04 by downloading each release and comparing the computed sha1
with that published file. wordpress.org serves no `.sha256` checksum file; a request for one
returns the tarball itself.

## Ports

Nothing binds a public interface. The SDK harness uses 18485 and may hold further ports for its
own fixtures, so Core defaults to 18486 and accepts `WP_TEST_PORT=auto`, which takes the first
free port between `WP_TEST_PORT_RANGE_START` and `WP_TEST_PORT_RANGE_END`. `up` refuses an
occupied port immediately and names the container holding it instead of waiting for a timeout.

## Smoke suite

`make smoke` runs the Smoke suite against the site that is already up. It does not start
or remove that site. The suite copies the plugin into the site, activates it, and asserts
the kernel booted on a fresh load and on a web request. It then includes the bootstrap on
that site's PHP with `$wp_version` set below 6.9 and set to a non-string, and includes it
again on PHP 8.2 (`php:8.2-cli`, `--network none`, no published port). A fatal in either
case fails the suite. The WordPress check runs in the version guard after the autoloader.
That include does not load WordPress, so the guard finds no hook functions and returns.
The PHP 8.2 include returns before the autoloader. See `docs/version-guard.md`. Passwords stay in `.env.test`; the suite reads only the project name and the port.

```bash
tools/build-wordpress-fixture 6.9.12 8.3
WP_TEST_WORDPRESS_IMAGE=joos-core-wordpress:6.9.12-php8.3 \
  WP_TEST_EXPECT_VERSION=6.9.12 \
  WP_TEST_PORT=auto \
  tools/test-wordpress up
make smoke
tools/test-wordpress down
```

WordPress 7.1.5 on PHP 8.5 is the official image, so that pair needs no fixture build:

```bash
WP_TEST_WORDPRESS_IMAGE=wordpress:7.1.5-php8.5-apache \
  WP_TEST_EXPECT_VERSION=7.1.5 \
  WP_TEST_PORT=auto \
  tools/test-wordpress up
make smoke
tools/test-wordpress down
```

`up` prints the WordPress version. The PHP version is the WordPress container's, which
the suite reads from that container.

## Integration suite

`make test-integration` runs `tests/Integration` against the running disposable site; start it with
`tools/test-wordpress up` first. See `docs/migrations.md` for what it asserts.
