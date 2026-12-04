<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

/**
 * Checks a spike report against the pinned versions and the three acceptance criteria.
 * Usage: php assert-report.php <report.json>
 */

$reportPath = $argv[1] ?? '';

if ($reportPath === '' || !is_file($reportPath)) {
    fwrite(STDERR, "assert-report: usage: assert-report.php <report.json>\n");
    exit(2);
}

$report = json_decode((string) file_get_contents($reportPath), true);
$pins = pins(__DIR__ . '/pins.env');

if (!is_array($report)) {
    fwrite(STDERR, "assert-report: the report is not a JSON object\n");
    exit(1);
}

$failures = [];
$fail = static function (string $message) use (&$failures): void {
    $failures[] = $message;
};

$at = static function (array $data, string $path) use ($fail): mixed {
    $cursor = $data;

    foreach (explode('.', $path) as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            $fail('missing ' . $path);

            return null;
        }

        $cursor = $cursor[$part];
    }

    return $cursor;
};

$same = static function (mixed $actual, mixed $expected, string $label) use ($fail): void {
    if ($actual !== $expected) {
        $fail($label . ' was ' . json_encode($actual) . ', expected ' . json_encode($expected));
    }
};

$metaImage = $at($report, 'meta.wp_image');
$same($metaImage, $pins['WP_IMAGE'] ?? '', 'meta.wp_image');
$imageId = $at($report, 'meta.wp_image_id');

if (!is_string($imageId) || !str_starts_with($imageId, 'sha256:')) {
    $fail('meta.wp_image_id is not an image id');
}

if (!is_string($at($report, 'meta.measured_at')) || $at($report, 'meta.measured_at') === '') {
    $fail('meta.measured_at is empty');
}

$same($at($report, 'meta.wpcli_image'), $pins['WPCLI_IMAGE'] ?? '', 'meta.wpcli_image');
$same($at($report, 'meta.php_cli'), $pins['PHP_VERSION'] ?? '', 'meta.php_cli');

if (!is_string($at($report, 'meta.wpcli_php')) || $at($report, 'meta.wpcli_php') === '') {
    $fail('meta.wpcli_php is empty');
}

$same($at($report, 'observed.wordpress'), $pins['WP_VERSION'] ?? '', 'observed.wordpress');
$same($at($report, 'observed.php_cli'), $pins['PHP_VERSION'] ?? '', 'observed.php_cli');
$same($at($report, 'observed.php_apache'), $pins['PHP_VERSION'] ?? '', 'observed.php_apache');
$same($at($report, 'observed.php_apache_sapi'), 'apache2handler', 'observed.php_apache_sapi');
$same($at($report, 'observed.php_probe'), $pins['PHP_VERSION'] ?? '', 'observed.php_probe');
$same($at($report, 'observed.php_probe_sapi'), 'cli', 'observed.php_probe_sapi');
$same($at($report, 'observed.woocommerce'), $pins['WOOCOMMERCE_VERSION'] ?? '', 'observed.woocommerce');
$same($at($report, 'observed.yoast'), $pins['YOAST_VERSION'] ?? '', 'observed.yoast');
$same($at($report, 'observed.core_install'), 'prefixed-tree', 'observed.core_install');
$same($at($report, 'observed.core_autoload'), 'autoload.php', 'observed.core_autoload');
$same($at($report, 'observed.composer_autoload_present'), false, 'observed.composer_autoload_present');

if (!is_string($at($report, 'observed.core')) || $at($report, 'observed.core') === '') {
    $fail('observed.core version is empty');
}

$expectedActive = [
    'jooservices-core/jooservices-core.php',
    'woocommerce/woocommerce.php',
    'wordpress-seo/wp-seo.php',
];
$active = $at($report, 'observed.plugins_active');

if (is_array($active)) {
    $sorted = $active;
    sort($sorted);
    $same($sorted, $expectedActive, 'observed.plugins_active');
}

$expectedPackages = [
    'opis/json-schema' => $pins['OPIS_JSON_SCHEMA_VERSION'] ?? '',
    'opis/string' => $pins['OPIS_STRING_VERSION'] ?? '',
    'opis/uri' => $pins['OPIS_URI_VERSION'] ?? '',
];
$bundled = $at($report, 'bundled_packages');
$actualPackages = [];

if (is_array($bundled)) {
    foreach ($bundled as $package) {
        if (is_array($package) && isset($package['name'], $package['version'])) {
            $actualPackages[(string) $package['name']] = (string) $package['version'];
        }
    }
}

$same($actualPackages, $expectedPackages, 'bundled_packages');

$prefixedNamespaces = [
    'opis/json-schema' => 'JOOservices\\Core\\Vendor\\Opis\\JsonSchema',
    'opis/string' => 'JOOservices\\Core\\Vendor\\Opis\\String',
    'opis/uri' => 'JOOservices\\Core\\Vendor\\Opis\\Uri',
];

$pluginReports = is_array($report['plugins'] ?? null) ? $report['plugins'] : [];

foreach (['woocommerce', 'wordpress-seo', 'jooservices-core'] as $plugin) {
    $pluginReport = is_array($pluginReports[$plugin] ?? null) ? $pluginReports[$plugin] : [];
    $files = $at($report, 'plugins.' . $plugin . '.php_files');
    $classes = $at($report, 'plugins.' . $plugin . '.classes');

    if (!is_int($files) || $files < 1) {
        $fail($plugin . ' php_files was not counted');
    }

    if (!is_int($classes) || $classes < 1) {
        $fail($plugin . ' classes were not counted');
    }

    foreach ($expectedPackages as $package => $version) {
        $packages = is_array($pluginReport['packages'] ?? null) ? $pluginReport['packages'] : [];
        $entry = $packages[$package] ?? null;

        if (!is_array($entry)) {
            $fail($plugin . ' has no package entry for ' . $package);
            continue;
        }

        foreach (['shipped', 'versions', 'namespaces', 'mentions'] as $field) {
            if (!array_key_exists($field, $entry)) {
                $fail($plugin . ' ' . $package . ' is missing ' . $field);
            }
        }

        if (!is_bool($entry['shipped'] ?? null)) {
            $fail($plugin . ' ' . $package . ' shipped is not a boolean');
            continue;
        }

        if ($entry['shipped'] === true && ($entry['versions'] ?? []) === [] && ($entry['namespaces'] ?? []) === []) {
            $fail($plugin . ' ' . $package . ' is shipped without a version or a namespace');
        }
    }
}

$corePackages = is_array($pluginReports['jooservices-core']['packages'] ?? null)
    ? $pluginReports['jooservices-core']['packages']
    : [];

foreach ($prefixedNamespaces as $package => $namespace) {
    $namespaces = is_array($corePackages[$package] ?? null) ? ($corePackages[$package]['namespaces'] ?? []) : [];

    if (!is_array($namespaces) || !in_array($namespace, $namespaces, true)) {
        $fail('prefixed namespace ' . $namespace . ' was not found in the installed core tree');
    }

    if (($corePackages[$package]['shipped'] ?? false) !== true) {
        $fail('core tree did not ship ' . $package);
    }
}

$same($at($report, 'collisions'), [], 'collisions');
$same($at($report, 'core_unprefixed_opis'), [], 'core_unprefixed_opis');
$same($at($report, 'errors.boot'), [], 'errors.boot');
$same($at($report, 'errors.capability'), [], 'errors.capability');

if (!is_int($at($report, 'neighbour_overlaps.total')) || !is_array($at($report, 'neighbour_overlaps.items'))) {
    $fail('neighbour_overlaps was not recorded');
}

$pages = [
    'front' => ['authenticated' => false, 'title' => true, 'admin' => false],
    'admin-dashboard' => ['authenticated' => true, 'title' => false, 'admin' => true],
    'admin-plugins' => ['authenticated' => true, 'title' => false, 'admin' => true],
];

foreach (['baseline' => 'not-booted', 'core' => 'booted'] as $phase => $kernel) {
    foreach ($pages as $id => $expect) {
        $phasePages = is_array($report['pages'][$phase] ?? null) ? $report['pages'][$phase] : [];
        $page = $phasePages[$id] ?? null;

        if (!is_array($page)) {
            $fail('missing pages.' . $phase . '.' . $id);
            continue;
        }

        $same($page['status'] ?? null, 200, $phase . ' ' . $id . ' status');
        $same($page['authenticated'] ?? null, $expect['authenticated'], $phase . ' ' . $id . ' authenticated');
        $same($page['kernel'] ?? null, $kernel, $phase . ' ' . $id . ' kernel');
        $same($page['php'] ?? null, $pins['PHP_VERSION'] ?? '', $phase . ' ' . $id . ' php');
        $same($page['sapi'] ?? null, 'apache2handler', $phase . ' ' . $id . ' sapi');
        $same($page['body_diagnostics'] ?? null, [], $phase . ' ' . $id . ' body diagnostics');
        $same($page['log_diagnostics'] ?? null, [], $phase . ' ' . $id . ' log diagnostics');

        if (!is_string($page['debug_log'] ?? null) || trim($page['debug_log']) !== '') {
            $fail($phase . ' ' . $id . ' debug.log was not empty');
        }

        if (!is_int($page['bytes'] ?? null) || $page['bytes'] < 200) {
            $fail($phase . ' ' . $id . ' body was too small');
        }

        if (!is_string($page['requested_url'] ?? null) || !str_starts_with($page['requested_url'], 'http://127.0.0.1:')) {
            $fail($phase . ' ' . $id . ' was not requested on loopback');
        }

        $path = is_string($page['final_url'] ?? null) ? (string) parse_url($page['final_url'], PHP_URL_PATH) : '';

        if ($id === 'front' && $path !== '/' && $path !== '') {
            $fail($phase . ' front final path was ' . $path);
        }

        if ($id === 'admin-dashboard' && !str_starts_with($path, '/wp-admin')) {
            $fail($phase . ' dashboard final path was ' . $path);
        }

        if ($id === 'admin-plugins' && !str_contains($path, 'plugins.php')) {
            $fail($phase . ' plugins final path was ' . $path);
        }

        if ($expect['title'] && ($page['contains_title'] ?? false) !== true) {
            $fail($phase . ' ' . $id . ' did not contain the site title');
        }

        if ($expect['admin'] && ($page['contains_wpwrap'] ?? false) !== true) {
            $fail($phase . ' ' . $id . ' did not render wp-admin');
        }
    }
}

$pageReports = is_array($report['pages'] ?? null) ? $report['pages'] : [];
$baselinePlugins = is_array($pageReports['baseline']['admin-plugins'] ?? null)
    ? ($pageReports['baseline']['admin-plugins']['contains_plugins'] ?? [])
    : [];
$corePlugins = is_array($pageReports['core']['admin-plugins'] ?? null)
    ? ($pageReports['core']['admin-plugins']['contains_plugins'] ?? [])
    : [];
$same($baselinePlugins['woocommerce/woocommerce.php'] ?? null, true, 'baseline plugins lists WooCommerce');
$same($baselinePlugins['wordpress-seo/wp-seo.php'] ?? null, true, 'baseline plugins lists Yoast');
$same($baselinePlugins['jooservices-core/jooservices-core.php'] ?? null, false, 'baseline plugins lists Core before it is installed');
$same($corePlugins['woocommerce/woocommerce.php'] ?? null, true, 'core plugins lists WooCommerce');
$same($corePlugins['wordpress-seo/wp-seo.php'] ?? null, true, 'core plugins lists Yoast');
$same($corePlugins['jooservices-core/jooservices-core.php'] ?? null, true, 'core plugins lists Core');

$capability = $at($report, 'capability');

if (is_array($capability)) {
    $same($capability['kernel_booted'] ?? null, true, 'capability.kernel_booted');
    $same($capability['resolved_key'] ?? null, 'spike.prefixed.answer@v1', 'capability.resolved_key');
    $same($capability['input_schema'] ?? null, 'person.json', 'capability.input_schema');
    $same($capability['clean_violations'] ?? null, 0, 'capability.clean_violations');
    $same($capability['failing_count'] ?? null, 1, 'capability.failing_count');
    $same($capability['failing_pointer'] ?? null, '/home/city', 'capability.failing_pointer');
    $same($capability['unprefixed_opis_loaded'] ?? null, false, 'capability.unprefixed_opis_loaded');
    $same($capability['php'] ?? null, $pins['PHP_VERSION'] ?? '', 'capability.php');
    $same($capability['sapi'] ?? null, 'cli', 'capability.sapi');

    if (!is_string($capability['schema_class'] ?? null) || !str_starts_with($capability['schema_class'], 'JOOservices\\Core\\Vendor\\Opis\\')) {
        $fail('capability.schema_class is not a prefixed Opis class');
    }

    if (!is_string($capability['failing_message'] ?? null) || $capability['failing_message'] === '') {
        $fail('capability.failing_message is empty');
    }

    foreach (
        [
            'kernel_file' => '/wp-content/plugins/jooservices-core/src/Kernel/Kernel.php',
            'schema_loader_file' => '/wp-content/plugins/jooservices-core/src/Capability/Schema/SchemaLoader.php',
        ] as $field => $suffix
    ) {
        if (!is_string($capability[$field] ?? null) || !str_contains($capability[$field], $suffix)) {
            $fail('capability.' . $field . ' is not the installed prefixed file');
        }
    }
}

$limit = $at($report, 'ac2_limit');

if (!is_string($limit) || !str_contains($limit, 'JOOWP-96')) {
    $fail('ac2_limit does not record that the REST adapter is JOOWP-96');
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, 'assert-report: ' . $failure . "\n");
    }

    fwrite(STDERR, 'assert-report: ' . count($failures) . " failure(s)\n");
    exit(1);
}

fwrite(STDOUT, "assert-report: ok\n");

/**
 * @return array<string, string>
 */
function pins(string $path): array
{
    $values = [];

    foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $values[$key] = $value;
    }

    return $values;
}
