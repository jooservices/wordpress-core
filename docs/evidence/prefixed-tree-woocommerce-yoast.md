# JOOWP-78 — Prefixed vendor tree beside WooCommerce and Yoast

Owner: JOOWP-78 (measurement spike, not a feature).
Measured: 2026-12-04T18:14:47+00:00.
Harness: `tools/spikes/prefixed-tree`.
Question: a site that already runs WooCommerce and Yoast can also load Core from the prefixed tree, with no class, function or namespace collision and no PHP notice, and a capability still resolves and validates.

## Conclusion

The prefixed tree loaded beside WooCommerce 11.3.1 and Yoast SEO 29.0 on WordPress 7.1.5 and PHP 8.3.37.

No class or function declared by the installed Core tree was also declared by WooCommerce or Yoast. Core's copy of Opis lives under `JOOservices\Core\Vendor\Opis\`. The unprefixed `Opis\` classes were not loaded. The six page loads below produced no PHP notice, warning, deprecation or fatal. The CLI activation bootstrap printed 1 PHP diagnostic. That output is recorded under Activation bootstrap and is separate from the page loads. In a PHP process inside that site the kernel was booted, `spike.prefixed.answer@v1` resolved from the registry, and the schema loader accepted one document and rejected another at `/home/city`.

## Versions

| Piece | Version |
| --- | --- |
| WordPress image | `wordpress:7.1.5-php8.3-apache` |
| WordPress image id | `sha256:5514072bf6fadd563e98959724880fbc0afb99455a8644e878d373aabf7706d5` |
| WordPress | 7.1.5 |
| PHP, Apache SAPI | 8.3.37 (`apache2handler`) |
| PHP, CLI in that image | 8.3.37 |
| PHP, capability probe | 8.3.37 (`cli`) |
| wp-cli image | `wordpress:cli-php8.5` |
| PHP, wp-cli | 8.5.13 |
| WooCommerce | 11.3.1 |
| Yoast SEO (`wordpress-seo`) | 29.0 |
| JOOservices WordPress Core | 0.1.0 |
| Prefixed tree files | 266 |

Core was installed from `build/vendor-prefixed` (`prefixed-tree`). The installed entry requires `autoload.php`. Composer's `vendor/autoload.php` was present in the plugin directory: no.

Active plugins:

- `jooservices-core/jooservices-core.php`
- `woocommerce/woocommerce.php`
- `wordpress-seo/wp-seo.php`

## Packages Core bundles

The versions are the ones `composer.lock` installed and `make vendor-prefix` copied. A package is shipped when its code or its installed version is in the plugin. A composer `require` constraint alone is a mention, not a shipped copy.

| Package | Core lock | Core tree | WooCommerce | Yoast SEO |
| --- | --- | --- | --- | --- |
| `opis/json-schema` | 2.6.3 | `JOOservices\Core\Vendor\Opis\JsonSchema`, `JOOservices\Core\Vendor\Opis\JsonSchema\Errors`, `JOOservices\Core\Vendor\Opis\JsonSchema\Exceptions` +14 more | 2.6.0, 2.6.0.0; `Opis\JsonSchema`, `Opis\JsonSchema\Errors`, `Opis\JsonSchema\Exceptions` +14 more | not shipped |
| `opis/string` | 2.2.0 | `JOOservices\Core\Vendor\Opis\String`, `JOOservices\Core\Vendor\Opis\String\Exception` | 2.1.0, 2.1.0.0; `Opis\String`, `Opis\String\Exception` | not shipped |
| `opis/uri` | 1.2.0 | `JOOservices\Core\Vendor\Opis\Uri` | 1.1.0, 1.1.0.0; `Opis\Uri` | not shipped |

Unprefixed `Opis\` namespaces in the installed Core tree: 0.

## Collisions

A collision is the same class or function name declared both in the installed Core tree and in WooCommerce or Yoast. The same namespace string is not, by itself, a collision: `JOOservices\Core\Vendor\Opis\JsonSchema\Validator` and `Opis\JsonSchema\Validator` are different names.

Core collisions: 0.

Files scanned:

| Plugin | PHP files | Classes | Functions |
| --- | ---: | ---: | ---: |
| WooCommerce | 3659 | 2927 | 4325 |
| Yoast SEO | 1723 | 1677 | 503 |
| Core | 260 | 254 | 64 |

WooCommerce and Yoast also share 11 class or function names with each other. Those overlaps do not involve Core. The report keeps the first 30.

## Pages

Both passes requested the same three URLs. `WP_DEBUG`, `WP_DEBUG_DISPLAY` and `WP_DEBUG_LOG` were on. Display and the response body were checked for PHP diagnostics, and `wp-content/debug.log` was removed before each request and read after it. The first pass is WooCommerce and Yoast only. The second pass adds Core. A must-use plugin recorded whether `JOOservices\Core\Kernel\Kernel::booted()` was true at shutdown, plus the PHP version and SAPI of that request.

Requests:

1. Front page, anonymous `GET /`.
2. Dashboard, authenticated as `joos_core_admin`, `GET /wp-admin/index.php`.
3. Plugins screen, authenticated as `joos_core_admin`, `GET /wp-admin/plugins.php`.

### Before Core was installed

#### Front page

- Requested: `http://127.0.0.1:18487/`
- Final: `http://127.0.0.1:18487/`
- HTTP status: 200
- Redirects followed: 0
- Body bytes: 77180
- Authenticated: no
- Kernel: `not-booted`
- PHP: 8.3.37 (`apache2handler`)
- debug.log was not created.
- Response body and debug log diagnostics: none.

#### Dashboard

- Requested: `http://127.0.0.1:18487/wp-admin/index.php`
- Final: `http://127.0.0.1:18487/wp-admin/admin.php?page=wpseo_installation_successful_free`
- HTTP status: 200
- Redirects followed: 2
- Body bytes: 226351
- Authenticated: yes
- Kernel: `not-booted`
- PHP: 8.3.37 (`apache2handler`)
- debug.log was not created.
- Response body and debug log diagnostics: none.

#### Plugins screen

- Requested: `http://127.0.0.1:18487/wp-admin/plugins.php`
- Final: `http://127.0.0.1:18487/wp-admin/plugins.php`
- HTTP status: 200
- Redirects followed: 0
- Body bytes: 245859
- Authenticated: yes
- Kernel: `not-booted`
- PHP: 8.3.37 (`apache2handler`)
- debug.log was not created.
- Response body and debug log diagnostics: none.

### With the prefixed Core tree active

#### Front page

- Requested: `http://127.0.0.1:18487/`
- Final: `http://127.0.0.1:18487/`
- HTTP status: 200
- Redirects followed: 0
- Body bytes: 84979
- Authenticated: no
- Kernel: `booted`
- PHP: 8.3.37 (`apache2handler`)
- debug.log was not created.
- Response body and debug log diagnostics: none.

#### Dashboard

- Requested: `http://127.0.0.1:18487/wp-admin/index.php`
- Final: `http://127.0.0.1:18487/wp-admin/index.php`
- HTTP status: 200
- Redirects followed: 0
- Body bytes: 284787
- Authenticated: yes
- Kernel: `booted`
- PHP: 8.3.37 (`apache2handler`)
- debug.log was not created.
- Response body and debug log diagnostics: none.

#### Plugins screen

- Requested: `http://127.0.0.1:18487/wp-admin/plugins.php`
- Final: `http://127.0.0.1:18487/wp-admin/plugins.php`
- HTTP status: 200
- Redirects followed: 0
- Body bytes: 247455
- Authenticated: yes
- Kernel: `booted`
- PHP: 8.3.37 (`apache2handler`)
- debug.log was not created.
- Response body and debug log diagnostics: none.

## Capability

No transport adapter exists yet. The REST adapter is JOOWP-96. On this site, Core answering means the prefixed tree loads, the kernel boots, a capability resolves from the registry, and the schema loader validates a document. No REST route was added.

The probe ran in the WordPress container after `wp-load.php`, so WooCommerce, Yoast and the prefixed Core plugin were loaded. It registered `spike.prefixed.answer@v1`, resolved that key, loaded `person.json` through the schema loader (that file `$ref`s `address.json`), and validated two documents.

| Check | Result |
| --- | --- |
| Kernel booted | yes |
| Kernel file | `/var/www/html/wp-content/plugins/jooservices-core/src/Kernel/Kernel.php` |
| Schema loader file | `/var/www/html/wp-content/plugins/jooservices-core/src/Capability/Schema/SchemaLoader.php` |
| Resolved key | `spike.prefixed.answer@v1` |
| Input schema | `person.json` |
| Compiled schema class | `JOOservices\Core\Vendor\Opis\JsonSchema\Schemas\ObjectSchema` |
| Conforming document violations | 0 |
| Failing document violations | 1 |
| Failing pointer | `/home/city` |
| Failing message | Minimum string length is 4, found 2 |
| Unprefixed Opis loaded | no |
| Probe boot errors | 0 |
| Probe capability errors | 0 |

## Activation bootstrap

Each plugin is activated by `activate.php`, then `plugin-state.php` checks that it is active. Both run in the site container's PHP CLI and load WordPress directly. Their output is kept apart from the page `debug.log`.

| Plugin | PHP diagnostics |
| --- | --- |
| `woocommerce/woocommerce.php` | Notice: Function _load_textdomain_just_in_time was called <strong>incorrectly</strong>. Translation loading for the <code>woocommerce</code> domain was triggered too early. This is usually an indicator for some code in the plugin or theme running too early. Translations should be loaded at the <code>init</code> action or later. Please see <a href="https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/">Debugging in WordPress</a> for more information. (This message was added in version 6.7.0.) in /var/www/html/wp-includes/functions.php on line 6260 |
| `wordpress-seo/wp-seo.php` | none |
| `jooservices-core/jooservices-core.php` | none |

## What the shared harness does not do

`tools/test-wordpress` and `compose.test.yaml` were not changed.

- `tools/test-wordpress up` starts WordPress, installs the database and writes an environment file. It does not install WooCommerce or Yoast, does not define `WP_DEBUG` or `WP_DEBUG_DISPLAY`, and does not install Core. This harness calls `up` and `down` and does that work itself. The environment file is `/tmp/joowp-78-prefixed-tree.env`, not `.env.test`, so the integration and smoke stages do not reuse this site.
- `compose.test.yaml` pins the wp-cli service to `wordpress:cli-php8.5` and the default WordPress image to `wordpress:php8.5-apache`. This run sets `WP_TEST_WORDPRESS_IMAGE` to the pinned PHP 8.3 tag. The CLI image stays what the compose file declares. Its www-data user is uid 82, and the site image owns `wp-content` as uid 33, so `wp plugin install` cannot create `wp-content/upgrade`. This harness downloads each pinned zip inside the site container and extracts it with `ZipArchive` as that container's www-data. The CLI image is observed only for its PHP version. Activation, the HTTP requests and the capability probe run in the WordPress container.
- `build/vendor-prefixed` has no plugin header. Its autoloader is `autoload.php` at the tree root. `jooservices-core.php` in the repository requires `vendor/autoload.php`, which is Composer's autoload on the development checkout and would load unprefixed `Opis\`. The smoke harness copies `src/` plus that Composer `vendor/`. This harness copies `build/vendor-prefixed` and changes the autoload path only in the copy installed on the disposable site.
- The disposable site also defines `WP_MEMORY_LIMIT`, `WP_MAX_MEMORY_LIMIT` and `DISABLE_WP_CRON`. Those let the three plugins boot and keep a page load from spawning wp-cron. They are not product settings.

## Commands

From the repository root, after `composer install`:

```bash
make spike-prefixed-tree
```

That runs `tools/spikes/prefixed-tree/run.sh`, which runs `php tools/vendor-prefix`, starts the disposable site, installs the pinned plugins, loads the pages, runs the probe, and writes this note and `tools/spikes/prefixed-tree/results/report.json`.
