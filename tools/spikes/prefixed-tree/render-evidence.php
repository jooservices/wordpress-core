<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

/**
 * Writes the evidence note from a spike report.
 * Usage: php render-evidence.php <report.json> <out.md>
 */

$reportPath = $argv[1] ?? '';
$out = $argv[2] ?? '';

if ($reportPath === '' || $out === '') {
    fwrite(STDERR, "render-evidence: usage: render-evidence.php <report.json> <out.md>\n");
    exit(2);
}

$report = json_decode((string) file_get_contents($reportPath), true);

if (!is_array($report)) {
    fwrite(STDERR, "render-evidence: the report is not a JSON object\n");
    exit(1);
}

$meta = is_array($report['meta'] ?? null) ? $report['meta'] : [];
$observed = is_array($report['observed'] ?? null) ? $report['observed'] : [];
$capability = is_array($report['capability'] ?? null) ? $report['capability'] : [];
$pages = is_array($report['pages'] ?? null) ? $report['pages'] : [];
$plugins = is_array($report['plugins'] ?? null) ? $report['plugins'] : [];
$collisions = is_array($report['collisions'] ?? null) ? $report['collisions'] : [];
$neighbours = is_array($report['neighbour_overlaps'] ?? null) ? $report['neighbour_overlaps'] : [];
$errors = is_array($report['errors'] ?? null) ? $report['errors'] : [];
$bootErrors = is_array($errors['boot'] ?? null) ? $errors['boot'] : [];
$capabilityErrors = is_array($errors['capability'] ?? null) ? $errors['capability'] : [];

$pageDiagnostics = 0;

foreach ($pages as $phase) {
    if (!is_array($phase)) {
        continue;
    }

    foreach ($phase as $page) {
        if (!is_array($page)) {
            continue;
        }

        $pageDiagnostics += count($page['body_diagnostics'] ?? []) + count($page['log_diagnostics'] ?? []);

        if (trim((string) ($page['debug_log'] ?? '')) !== '') {
            $pageDiagnostics++;
        }
    }
}

$activation = is_array($report['activation'] ?? null) ? $report['activation'] : [];
$activationDiagnostics = 0;

foreach ($activation as $row) {
    if (is_array($row)) {
        $activationDiagnostics += count($row['diagnostics'] ?? []);
    }
}

$cleanPages = $pageDiagnostics === 0 && $bootErrors === [] && $capabilityErrors === [];
$cleanCollisions = $collisions === [];
$capabilityOk = ($capability['kernel_booted'] ?? false) === true
    && ($capability['resolved_key'] ?? '') === 'spike.prefixed.answer@v1'
    && ($capability['clean_violations'] ?? null) === 0
    && ($capability['failing_pointer'] ?? '') === '/home/city'
    && ($capability['unprefixed_opis_loaded'] ?? true) === false
    && is_string($capability['schema_class'] ?? null)
    && str_starts_with($capability['schema_class'], 'JOOservices\\Core\\Vendor\\Opis\\');

$lines = [];
$lines[] = '# JOOWP-78 — Prefixed vendor tree beside WooCommerce and Yoast';
$lines[] = '';
$lines[] = 'Owner: JOOWP-78 (measurement spike, not a feature).';
$lines[] = 'Measured: ' . (string) ($meta['measured_at'] ?? '') . '.';
$lines[] = 'Harness: `tools/spikes/prefixed-tree`.';
$lines[] = 'Question: a site that already runs WooCommerce and Yoast can also load Core from the prefixed tree, with no class, function or namespace collision and no PHP notice, and a capability still resolves and validates.';
$lines[] = '';
$lines[] = '## Conclusion';
$lines[] = '';

if ($cleanCollisions && $cleanPages && $capabilityOk) {
    $lines[] = 'The prefixed tree loaded beside WooCommerce ' . (string) ($observed['woocommerce'] ?? '')
        . ' and Yoast SEO ' . (string) ($observed['yoast'] ?? '')
        . ' on WordPress ' . (string) ($observed['wordpress'] ?? '')
        . ' and PHP ' . (string) ($observed['php_apache'] ?? '') . '.';
    $lines[] = '';
    $lines[] = 'No class or function declared by the installed Core tree was also declared by WooCommerce or Yoast. '
        . 'Core\'s copy of Opis lives under `JOOservices\\Core\\Vendor\\Opis\\`. The unprefixed `Opis\\` classes were not loaded. '
        . 'The six page loads below produced no PHP notice, warning, deprecation or fatal. '
        . activation_sentence($activationDiagnostics) . ' '
        . 'In a PHP process inside that site the kernel was booted, `spike.prefixed.answer@v1` resolved from the registry, '
        . 'and the schema loader accepted one document and rejected another at `/home/city`.';
} else {
    $lines[] = 'The run did not meet every acceptance check. Collisions recorded: ' . count($collisions)
        . '. Page and probe diagnostics: ' . ($pageDiagnostics + count($bootErrors) + count($capabilityErrors))
        . '. Capability checks passed: ' . ($capabilityOk ? 'yes' : 'no') . '.';
}

$lines[] = '';
$lines[] = '## Versions';
$lines[] = '';
$lines[] = '| Piece | Version |';
$lines[] = '| --- | --- |';
$lines[] = '| WordPress image | `' . (string) ($meta['wp_image'] ?? '') . '` |';
$lines[] = '| WordPress image id | `' . (string) ($meta['wp_image_id'] ?? '') . '` |';
$lines[] = '| WordPress | ' . (string) ($observed['wordpress'] ?? '') . ' |';
$lines[] = '| PHP, Apache SAPI | ' . (string) ($observed['php_apache'] ?? '') . ' (`' . (string) ($observed['php_apache_sapi'] ?? '') . '`) |';
$lines[] = '| PHP, CLI in that image | ' . (string) ($observed['php_cli'] ?? '') . ' |';
$lines[] = '| PHP, capability probe | ' . (string) ($observed['php_probe'] ?? '') . ' (`' . (string) ($observed['php_probe_sapi'] ?? '') . '`) |';
$lines[] = '| wp-cli image | `' . (string) ($meta['wpcli_image'] ?? '') . '` |';
$lines[] = '| PHP, wp-cli | ' . (string) ($meta['wpcli_php'] ?? '') . ' |';
$lines[] = '| WooCommerce | ' . (string) ($observed['woocommerce'] ?? '') . ' |';
$lines[] = '| Yoast SEO (`wordpress-seo`) | ' . (string) ($observed['yoast'] ?? '') . ' |';
$lines[] = '| JOOservices WordPress Core | ' . (string) ($observed['core'] ?? '') . ' |';
$lines[] = '| Prefixed tree files | ' . (string) ($meta['prefixed_files'] ?? '') . ' |';
$lines[] = '';
$lines[] = 'Core was installed from `build/vendor-prefixed` (`' . (string) ($observed['core_install'] ?? '') . '`). '
    . 'The installed entry requires `' . (string) ($observed['core_autoload'] ?? '') . '`. '
    . 'Composer\'s `vendor/autoload.php` was present in the plugin directory: '
    . (($observed['composer_autoload_present'] ?? true) === false ? 'no' : 'yes') . '.';
$lines[] = '';
$lines[] = 'Active plugins:';
$lines[] = '';

foreach (is_array($observed['plugins_active'] ?? null) ? $observed['plugins_active'] : [] as $plugin) {
    $lines[] = '- `' . (string) $plugin . '`';
}

$lines[] = '';
$lines[] = '## Packages Core bundles';
$lines[] = '';
$lines[] = 'The versions are the ones `composer.lock` installed and `make vendor-prefix` copied. '
    . 'A package is shipped when its code or its installed version is in the plugin. A composer `require` constraint alone is a mention, not a shipped copy.';
$lines[] = '';
$lines[] = '| Package | Core lock | Core tree | WooCommerce | Yoast SEO |';
$lines[] = '| --- | --- | --- | --- | --- |';

foreach (is_array($report['bundled_packages'] ?? null) ? $report['bundled_packages'] : [] as $package) {
    if (!is_array($package)) {
        continue;
    }

    $name = (string) ($package['name'] ?? '');
    $lines[] = '| `' . $name . '` | ' . (string) ($package['version'] ?? '') . ' | '
        . package_cell($plugins['jooservices-core'] ?? [], $name) . ' | '
        . package_cell($plugins['woocommerce'] ?? [], $name) . ' | '
        . package_cell($plugins['wordpress-seo'] ?? [], $name) . ' |';
}

$lines[] = '';
$lines[] = 'Unprefixed `Opis\\` namespaces in the installed Core tree: '
    . count(is_array($report['core_unprefixed_opis'] ?? null) ? $report['core_unprefixed_opis'] : []) . '.';
$lines[] = '';
$lines[] = '## Collisions';
$lines[] = '';
$lines[] = 'A collision is the same class or function name declared both in the installed Core tree and in WooCommerce or Yoast. '
    . 'The same namespace string is not, by itself, a collision: `JOOservices\\Core\\Vendor\\Opis\\JsonSchema\\Validator` and `Opis\\JsonSchema\\Validator` are different names.';
$lines[] = '';
$lines[] = 'Core collisions: ' . count($collisions) . '.';
$lines[] = '';

if ($collisions !== []) {
    foreach ($collisions as $collision) {
        if (!is_array($collision)) {
            continue;
        }

        $lines[] = '- ' . (string) ($collision['kind'] ?? '') . ' `' . (string) ($collision['name'] ?? '') . '`';
    }

    $lines[] = '';
}

$lines[] = 'Files scanned:';
$lines[] = '';
$lines[] = '| Plugin | PHP files | Classes | Functions |';
$lines[] = '| --- | ---: | ---: | ---: |';

foreach (['woocommerce' => 'WooCommerce', 'wordpress-seo' => 'Yoast SEO', 'jooservices-core' => 'Core'] as $key => $label) {
    $plugin = is_array($plugins[$key] ?? null) ? $plugins[$key] : [];
    $lines[] = '| ' . $label . ' | ' . (string) ($plugin['php_files'] ?? '') . ' | '
        . (string) ($plugin['classes'] ?? '') . ' | ' . (string) ($plugin['functions'] ?? '') . ' |';
}

$lines[] = '';
$lines[] = 'WooCommerce and Yoast also share ' . (string) ($neighbours['total'] ?? '0')
    . ' class or function names with each other. Those overlaps do not involve Core. The report keeps the first 30.';
$lines[] = '';
$lines[] = '## Pages';
$lines[] = '';
$lines[] = 'Both passes requested the same three URLs. `WP_DEBUG`, `WP_DEBUG_DISPLAY` and `WP_DEBUG_LOG` were on. '
    . 'Display and the response body were checked for PHP diagnostics, and `wp-content/debug.log` was removed before each request and read after it. '
    . 'The first pass is WooCommerce and Yoast only. The second pass adds Core. '
    . 'A must-use plugin recorded whether `JOOservices\\Core\\Kernel\\Kernel::booted()` was true at shutdown, plus the PHP version and SAPI of that request.';
$lines[] = '';
$lines[] = 'Requests:';
$lines[] = '';
$lines[] = '1. Front page, anonymous `GET /`.';
$lines[] = '2. Dashboard, authenticated as `joos_core_admin`, `GET /wp-admin/index.php`.';
$lines[] = '3. Plugins screen, authenticated as `joos_core_admin`, `GET /wp-admin/plugins.php`.';
$lines[] = '';

foreach (['baseline' => 'Before Core was installed', 'core' => 'With the prefixed Core tree active'] as $phase => $heading) {
    $lines[] = '### ' . $heading;
    $lines[] = '';
    $phasePages = is_array($pages[$phase] ?? null) ? $pages[$phase] : [];

    foreach (['front' => 'Front page', 'admin-dashboard' => 'Dashboard', 'admin-plugins' => 'Plugins screen'] as $id => $label) {
        $page = is_array($phasePages[$id] ?? null) ? $phasePages[$id] : [];
        $lines[] = '#### ' . $label;
        $lines[] = '';
        $lines[] = '- Requested: `' . (string) ($page['requested_url'] ?? '') . '`';
        $lines[] = '- Final: `' . (string) ($page['final_url'] ?? '') . '`';
        $lines[] = '- HTTP status: ' . (string) ($page['status'] ?? '');
        $lines[] = '- Redirects followed: ' . (string) ($page['redirects'] ?? '');
        $lines[] = '- Body bytes: ' . (string) ($page['bytes'] ?? '');
        $lines[] = '- Authenticated: ' . (($page['authenticated'] ?? false) === true ? 'yes' : 'no');
        $lines[] = '- Kernel: `' . (string) ($page['kernel'] ?? '') . '`';
        $lines[] = '- PHP: ' . (string) ($page['php'] ?? '') . ' (`' . (string) ($page['sapi'] ?? '') . '`)';
        $lines[] = '- ' . log_sentence($page);

        if (trim((string) ($page['debug_log'] ?? '')) !== '') {
            $lines[] = '';
            $lines[] = '```';
            $lines[] = (string) $page['debug_log'];
            $lines[] = '```';
        }

        $diagnostics = array_merge(
            is_array($page['body_diagnostics'] ?? null) ? $page['body_diagnostics'] : [],
            is_array($page['log_diagnostics'] ?? null) ? $page['log_diagnostics'] : [],
        );

        if ($diagnostics === []) {
            $lines[] = '- Response body and debug log diagnostics: none.';
        } else {
            $lines[] = '- Diagnostics:';
            $lines[] = '';
            $lines[] = '```';

            foreach ($diagnostics as $diagnostic) {
                $lines[] = (string) $diagnostic;
            }

            $lines[] = '```';
        }

        $lines[] = '';
    }
}

$lines[] = '## Capability';
$lines[] = '';
$lines[] = (string) ($report['ac2_limit'] ?? '');
$lines[] = '';
$lines[] = 'The probe ran in the WordPress container after `wp-load.php`, so WooCommerce, Yoast and the prefixed Core plugin were loaded. It registered `spike.prefixed.answer@v1`, resolved that key, loaded `person.json` through the schema loader (that file `$ref`s `address.json`), and validated two documents.';
$lines[] = '';
$lines[] = '| Check | Result |';
$lines[] = '| --- | --- |';
$lines[] = '| Kernel booted | ' . (($capability['kernel_booted'] ?? false) === true ? 'yes' : 'no') . ' |';
$lines[] = '| Kernel file | `' . (string) ($capability['kernel_file'] ?? '') . '` |';
$lines[] = '| Schema loader file | `' . (string) ($capability['schema_loader_file'] ?? '') . '` |';
$lines[] = '| Resolved key | `' . (string) ($capability['resolved_key'] ?? '') . '` |';
$lines[] = '| Input schema | `' . (string) ($capability['input_schema'] ?? '') . '` |';
$lines[] = '| Compiled schema class | `' . (string) ($capability['schema_class'] ?? '') . '` |';
$lines[] = '| Conforming document violations | ' . (string) ($capability['clean_violations'] ?? '') . ' |';
$lines[] = '| Failing document violations | ' . (string) ($capability['failing_count'] ?? '') . ' |';
$lines[] = '| Failing pointer | `' . (string) ($capability['failing_pointer'] ?? '') . '` |';
$lines[] = '| Failing message | ' . (string) ($capability['failing_message'] ?? '') . ' |';
$lines[] = '| Unprefixed Opis loaded | ' . (($capability['unprefixed_opis_loaded'] ?? true) === false ? 'no' : 'yes') . ' |';
$lines[] = '| Probe boot errors | ' . count($bootErrors) . ' |';
$lines[] = '| Probe capability errors | ' . count($capabilityErrors) . ' |';
$lines[] = '';

foreach (['boot' => $bootErrors, 'capability' => $capabilityErrors] as $phase => $list) {
    if ($list === []) {
        continue;
    }

    $lines[] = 'Probe ' . $phase . ' errors:';
    $lines[] = '';
    $lines[] = '```';

    foreach ($list as $error) {
        $lines[] = is_array($error) ? json_encode($error, JSON_UNESCAPED_SLASHES) : (string) $error;
    }

    $lines[] = '```';
    $lines[] = '';
}

$lines[] = '## Activation bootstrap';
$lines[] = '';
$lines[] = 'Each plugin is activated by `activate.php`, then `plugin-state.php` checks that it is active. '
    . 'Both run in the site container\'s PHP CLI and load WordPress directly. Their output is kept apart from the page `debug.log`.';
$lines[] = '';
$lines[] = '| Plugin | PHP diagnostics |';
$lines[] = '| --- | --- |';

foreach ($activation as $row) {
    if (!is_array($row)) {
        continue;
    }

    $diagnostics = is_array($row['diagnostics'] ?? null) ? $row['diagnostics'] : [];
    $text = $diagnostics === []
        ? 'none'
        : implode(' ', array_map(
            static fn (mixed $line): string => str_replace('|', '\\|', (string) $line),
            $diagnostics,
        ));
    $lines[] = '| `' . (string) ($row['plugin'] ?? '') . '` | ' . $text . ' |';
}

$lines[] = '';
$lines[] = '## What the shared harness does not do';
$lines[] = '';
$lines[] = '`tools/test-wordpress` and `compose.test.yaml` were not changed.';
$lines[] = '';
$lines[] = '- `tools/test-wordpress up` starts WordPress, installs the database and writes an environment file. It does not install WooCommerce or Yoast, does not define `WP_DEBUG` or `WP_DEBUG_DISPLAY`, and does not install Core. This harness calls `up` and `down` and does that work itself. The environment file is `/tmp/joowp-78-prefixed-tree.env`, not `.env.test`, so the integration and smoke stages do not reuse this site.';
$lines[] = '- `compose.test.yaml` pins the wp-cli service to `wordpress:cli-php8.5` and the default WordPress image to `wordpress:php8.5-apache`. This run sets `WP_TEST_WORDPRESS_IMAGE` to the pinned PHP 8.3 tag. The CLI image stays what the compose file declares. Its www-data user is uid 82, and the site image owns `wp-content` as uid 33, so `wp plugin install` cannot create `wp-content/upgrade`. This harness downloads each pinned zip inside the site container and extracts it with `ZipArchive` as that container\'s www-data. The CLI image is observed only for its PHP version. Activation, the HTTP requests and the capability probe run in the WordPress container.';
$lines[] = '- `build/vendor-prefixed` has no plugin header. Its autoloader is `autoload.php` at the tree root. `jooservices-core.php` in the repository requires `vendor/autoload.php`, which is Composer\'s autoload on the development checkout and would load unprefixed `Opis\\`. The smoke harness copies `src/` plus that Composer `vendor/`. This harness copies `build/vendor-prefixed` and changes the autoload path only in the copy installed on the disposable site.';
$lines[] = '- The disposable site also defines `WP_MEMORY_LIMIT`, `WP_MAX_MEMORY_LIMIT` and `DISABLE_WP_CRON`. Those let the three plugins boot and keep a page load from spawning wp-cron. They are not product settings.';
$lines[] = '';
$lines[] = '## Commands';
$lines[] = '';
$lines[] = 'From the repository root, after `composer install`:';
$lines[] = '';
$lines[] = '```bash';
$lines[] = 'make spike-prefixed-tree';
$lines[] = '```';
$lines[] = '';
$lines[] = 'That runs `tools/spikes/prefixed-tree/run.sh`, which runs `php tools/vendor-prefix`, starts the disposable site, installs the pinned plugins, loads the pages, runs the probe, and writes this note and `tools/spikes/prefixed-tree/results/report.json`.';
$lines[] = '';

$directory = dirname($out);

if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
    fwrite(STDERR, "render-evidence: could not create {$directory}\n");
    exit(1);
}

if (file_put_contents($out, implode("\n", $lines)) === false) {
    fwrite(STDERR, "render-evidence: could not write {$out}\n");
    exit(1);
}

echo "evidence_written\n";

/**
 * @param array<string, mixed> $plugin
 */
function package_cell(array $plugin, string $name): string
{
    $packages = is_array($plugin['packages'] ?? null) ? $plugin['packages'] : [];
    $entry = is_array($packages[$name] ?? null) ? $packages[$name] : null;

    if ($entry === null) {
        return 'not recorded';
    }

    if (($entry['shipped'] ?? false) !== true) {
        $mentions = is_array($entry['mentions'] ?? null) ? $entry['mentions'] : [];

        if ($mentions === []) {
            return 'not shipped';
        }

        $constraints = [];

        foreach ($mentions as $mention) {
            if (is_array($mention)) {
                $constraints[] = (string) ($mention['constraint'] ?? '');
            }
        }

        return 'not shipped (constraint ' . implode(', ', $constraints) . ')';
    }

    $versions = is_array($entry['versions'] ?? null) ? $entry['versions'] : [];
    $namespaces = is_array($entry['namespaces'] ?? null) ? $entry['namespaces'] : [];
    $parts = [];

    if ($versions !== []) {
        $parts[] = implode(', ', array_map(static fn (mixed $version): string => (string) $version, $versions));
    }

    if ($namespaces !== []) {
        $shown = array_slice($namespaces, 0, 3);
        $text = '`' . implode('`, `', array_map(static fn (mixed $namespace): string => (string) $namespace, $shown)) . '`';

        if (count($namespaces) > 3) {
            $text .= ' +' . (count($namespaces) - 3) . ' more';
        }

        $parts[] = $text;
    }

    return $parts === [] ? 'shipped' : implode('; ', $parts);
}

function activation_sentence(int $count): string
{
    if ($count === 0) {
        return 'The CLI activation bootstrap printed no PHP diagnostic.';
    }

    $noun = $count === 1 ? 'diagnostic' : 'diagnostics';

    return 'The CLI activation bootstrap printed ' . $count . ' PHP ' . $noun
        . '. That output is recorded under Activation bootstrap and is separate from the page loads.';
}

/**
 * @param array<string, mixed> $page
 */
function log_sentence(array $page): string
{
    $present = ($page['debug_log_present'] ?? false) === true;
    $empty = trim((string) ($page['debug_log'] ?? '')) === '';

    if (!$present && $empty) {
        return 'debug.log was not created.';
    }

    if ($present && $empty) {
        return 'debug.log existed and was empty.';
    }

    return 'debug.log:';
}
