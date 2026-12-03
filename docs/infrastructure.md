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
