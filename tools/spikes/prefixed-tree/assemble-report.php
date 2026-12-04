<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

/**
 * Merges the probe, the page captures and the lockfile into one report.
 * Usage: php assemble-report.php <workdir> <out.json>
 */

$work = $argv[1] ?? '';
$out = $argv[2] ?? '';
$root = dirname(__DIR__, 3);

if ($work === '' || $out === '') {
    fwrite(STDERR, "assemble-report: usage: assemble-report.php <workdir> <out.json>\n");
    exit(2);
}

$pins = pins(__DIR__ . '/pins.env');
$probe = read_json($work . '/probe.json');
$meta = read_json($work . '/meta.json');
$lock = read_json($root . '/composer.lock');
$bundled = bundled_from_lock($lock);
$expected = [
    'opis/json-schema' => $pins['OPIS_JSON_SCHEMA_VERSION'] ?? '',
    'opis/string' => $pins['OPIS_STRING_VERSION'] ?? '',
    'opis/uri' => $pins['OPIS_URI_VERSION'] ?? '',
];

foreach ($expected as $name => $version) {
    if (($bundled[$name] ?? '') !== $version) {
        fwrite(STDERR, "assemble-report: composer.lock {$name} is " . ($bundled[$name] ?? 'missing') . ", pin is {$version}\n");
        exit(1);
    }
}

require __DIR__ . '/diagnostics.php';

$pages = [];

foreach (['baseline', 'core'] as $phase) {
    foreach (['front', 'admin-dashboard', 'admin-plugins'] as $id) {
        $pages[$phase][$id] = read_json($work . '/pages/' . $phase . '-' . $id . '.json');
    }
}

$activation = [];

foreach (
    [
        'woocommerce/woocommerce.php',
        'wordpress-seo/wp-seo.php',
        'jooservices-core/jooservices-core.php',
    ] as $plugin
) {
    $path = $work . '/activate-' . str_replace('/', '-', $plugin) . '.log';
    $text = file_get_contents($path);

    if ($text === false) {
        fwrite(STDERR, "assemble-report: could not read {$path}\n");
        exit(1);
    }

    $activation[] = [
        'plugin' => $plugin,
        'diagnostics' => php_diagnostics($text),
    ];
}

$packages = [];

foreach ($expected as $name => $version) {
    $packages[] = ['name' => $name, 'version' => $version];
}

$versions = is_array($probe['plugin_versions'] ?? null) ? $probe['plugin_versions'] : [];
$report = [
    'meta' => $meta,
    'pins' => $pins,
    'observed' => [
        'wordpress' => $probe['wordpress'] ?? null,
        'php_cli' => $meta['php_cli'] ?? null,
        'php_apache' => $pages['core']['front']['php'] ?? null,
        'php_apache_sapi' => $pages['core']['front']['sapi'] ?? null,
        'php_probe' => $probe['php'] ?? null,
        'php_probe_sapi' => $probe['sapi'] ?? null,
        'woocommerce' => $versions['woocommerce'] ?? null,
        'yoast' => $versions['wordpress-seo'] ?? null,
        'core' => $versions['jooservices-core'] ?? null,
        'plugins_active' => $probe['plugins_active'] ?? null,
        'core_install' => $probe['core_install'] ?? null,
        'core_autoload' => $probe['core_autoload'] ?? null,
        'composer_autoload_present' => $probe['composer_autoload_present'] ?? null,
    ],
    'bundled_packages' => $packages,
    'plugins' => $probe['plugins'] ?? null,
    'collisions' => $probe['collisions'] ?? null,
    'neighbour_overlaps' => $probe['neighbour_overlaps'] ?? null,
    'core_unprefixed_opis' => $probe['core_unprefixed_opis'] ?? null,
    'errors' => $probe['errors'] ?? null,
    'fatal' => $probe['fatal'] ?? null,
    'pages' => $pages,
    'activation' => $activation,
    'capability' => $probe['capability'] ?? null,
    'ac2_limit' => 'No transport adapter exists yet. The REST adapter is JOOWP-96. '
        . 'On this site, Core answering means the prefixed tree loads, the kernel boots, '
        . 'a capability resolves from the registry, and the schema loader validates a document. '
        . 'No REST route was added.',
];

$encoded = json_encode(
    $report,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
);
$directory = dirname($out);

if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
    fwrite(STDERR, "assemble-report: could not create {$directory}\n");
    exit(1);
}

if (file_put_contents($out, $encoded . "\n") === false) {
    fwrite(STDERR, "assemble-report: could not write {$out}\n");
    exit(1);
}

echo "report_written\n";

/**
 * @return array<string, mixed>
 */
function read_json(string $path): array
{
    $contents = file_get_contents($path);

    if ($contents === false) {
        fwrite(STDERR, "assemble-report: could not read {$path}\n");
        exit(1);
    }

    $decoded = json_decode($contents, true);

    if (!is_array($decoded)) {
        fwrite(STDERR, "assemble-report: {$path} is not a JSON object\n");
        exit(1);
    }

    return $decoded;
}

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

/**
 * @param array<string, mixed> $lock
 * @return array<string, string>
 */
function bundled_from_lock(array $lock): array
{
    $found = [];
    $packages = $lock['packages'] ?? [];

    if (!is_array($packages)) {
        return $found;
    }

    foreach ($packages as $package) {
        if (!is_array($package) || !isset($package['name'], $package['version'])) {
            continue;
        }

        if (!is_string($package['name']) || !is_string($package['version'])) {
            continue;
        }

        if (in_array($package['name'], ['opis/json-schema', 'opis/string', 'opis/uri'], true)) {
            $found[$package['name']] = $package['version'];
        }
    }

    return $found;
}
