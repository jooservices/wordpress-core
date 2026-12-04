<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Kernel\Kernel;
use ReflectionClass;
use Throwable;

require __DIR__ . '/scan.php';

/**
 * Runs inside the disposable site. Scans the three plugins, loads WordPress, then resolves
 * one capability and validates a document through the prefixed schema loader.
 *
 * Usage: php probe.php <schema-dir> <out-json>
 */

$schemaDir = $argv[1] ?? '';
$out = $argv[2] ?? '';
$port = getenv('JOOS_SITE_PORT');

if ($schemaDir === '' || $out === '' || !is_string($port) || $port === '') {
    fwrite(STDERR, "probe: usage: probe.php <schema-dir> <out-json> with JOOS_SITE_PORT\n");
    exit(1);
}

$packages = ['opis/json-schema', 'opis/string', 'opis/uri'];
$plugins = [
    'woocommerce' => '/var/www/html/wp-content/plugins/woocommerce',
    'wordpress-seo' => '/var/www/html/wp-content/plugins/wordpress-seo',
    'jooservices-core' => '/var/www/html/wp-content/plugins/jooservices-core',
];
putenv('JOOS_SCAN_PROGRESS=1');
$scans = [];

foreach ($plugins as $name => $directory) {
    fwrite(STDERR, "probe: scanning {$name}\n");
    $scans[$name] = scan_tree($directory, $packages);
}

$collisions = collisions_between('jooservices-core', $scans['jooservices-core'], [
    'woocommerce' => $scans['woocommerce'],
    'wordpress-seo' => $scans['wordpress-seo'],
]);
$neighbours = neighbour_overlaps(
    $scans['woocommerce'],
    $scans['wordpress-seo'],
    'woocommerce',
    'wordpress-seo',
);
$unprefixed = array_values(array_filter(
    $scans['jooservices-core']['namespaces'],
    static fn (string $namespace): bool => $namespace === 'Opis' || str_starts_with($namespace, 'Opis\\'),
));
$summary = [];

foreach ($scans as $name => $scan) {
    $summary[$name] = [
        'php_files' => $scan['php_files'],
        'classes' => count($scan['classes']),
        'functions' => count($scan['functions']),
        'packages' => $scan['packages'],
    ];
}

unset($scans);

$errors = ['boot' => [], 'capability' => []];
$phase = 'boot';
$written = false;
$report = [
    'plugins' => $summary,
    'collisions' => $collisions,
    'neighbour_overlaps' => $neighbours,
    'core_unprefixed_opis' => $unprefixed,
];

$set = static function (string $key, mixed $value) use (&$report): void {
    $report[$key] = $value;
};

register_shutdown_function(static function () use (&$written, &$report, &$errors, $out): void {
    if ($written) {
        return;
    }

    $last = error_get_last();
    $report['errors'] = $errors;
    $report['fatal'] = $last;
    file_put_contents($out, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
});

set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$errors, &$phase): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    $errors[$phase][] = [
        'severity' => $severity,
        'message' => $message,
        'file' => $file,
        'line' => $line,
    ];

    return false;
});

$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $port;
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = $port;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';

require '/var/www/html/wp-load.php';

$phase = 'capability';

try {
    $pluginDir = '/var/www/html/wp-content/plugins/jooservices-core';
    $entry = file_get_contents($pluginDir . '/jooservices-core.php');
    $autoload = file_get_contents($pluginDir . '/autoload.php');
    $loaderSource = file_get_contents($pluginDir . '/src/Capability/Schema/SchemaLoader.php');

    if ($entry === false || $autoload === false || $loaderSource === false) {
        throw new \RuntimeException('the installed prefixed tree is missing its entry, autoload or schema loader');
    }

    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $active = get_option('active_plugins');

    if (!is_array($active)) {
        $active = [];
    }

    $versions = [];

    foreach (
        [
            'woocommerce' => 'woocommerce/woocommerce.php',
            'wordpress-seo' => 'wordpress-seo/wp-seo.php',
            'jooservices-core' => 'jooservices-core/jooservices-core.php',
        ] as $slug => $basename
    ) {
        $versions[$slug] = get_plugin_data(WP_PLUGIN_DIR . '/' . $basename, false, false)['Version'] ?? '';
    }

    sort($active);
    $set('wordpress', $GLOBALS['wp_version'] ?? null);
    $set('php', PHP_VERSION);
    $set('sapi', PHP_SAPI);
    $set('plugins_active', $active);
    $set('plugin_versions', $versions);
    $set('composer_autoload_present', is_file($pluginDir . '/vendor/autoload.php'));
    $set('core_install', core_install_kind($entry, $autoload, $loaderSource));
    $set('core_autoload', str_contains($entry, "__DIR__ . '/autoload.php'") ? 'autoload.php' : 'other');

    $registry = new CapabilityRegistry();
    $contract = new CapabilityContract(
        CapabilityKey::fromString('spike.prefixed.answer@v1'),
        new SchemaReference('person.json'),
        new SchemaReference('address.json'),
        new PolicyRequirement('spike.read'),
        SideEffectClass::PURE,
        TransactionMode::NONE,
        IdempotencyRule::IDEMPOTENT,
        new ExposureFlags(false, new AbilityExposure(false, false), false),
    );
    $registry->register($contract);
    $resolved = $registry->resolve(CapabilityKey::fromString('spike.prefixed.answer@v1'));
    $loader = new SchemaLoader('https://joos.test/schemas/', $schemaDir);
    $validator = new SchemaValidator($loader);
    $schema = $loader->load($resolved->inputSchema->fileName);
    $clean = $validator->validate(
        (object) ['home' => (object) ['zip' => '12345', 'city' => 'Hà Nội']],
        $schema,
    );
    $failing = $validator->validate(
        (object) ['home' => (object) ['zip' => '12345', 'city' => 'Hà']],
        $schema,
    );
    $kernelFile = (new ReflectionClass(Kernel::class))->getFileName();
    $loaderFile = (new ReflectionClass($loader))->getFileName();
    $set('capability', [
        'kernel_booted' => Kernel::booted(),
        'kernel_file' => $kernelFile === false ? '' : $kernelFile,
        'schema_loader_file' => $loaderFile === false ? '' : $loaderFile,
        'resolved_key' => $resolved->key->toString(),
        'input_schema' => $resolved->inputSchema->fileName,
        'schema_class' => $schema::class,
        'clean_violations' => count($clean),
        'failing_count' => count($failing),
        'failing_pointer' => $failing[0]->pointer ?? '',
        'failing_message' => $failing[0]->message ?? '',
        'unprefixed_opis_loaded' => class_exists('Opis\\JsonSchema\\Validator', false)
            || class_exists('Opis\\String\\UnicodeString', false)
            || class_exists('Opis\\Uri\\Uri', false),
        'php' => PHP_VERSION,
        'sapi' => PHP_SAPI,
    ]);
} catch (Throwable $failure) {
    $errors['capability'][] = [
        'severity' => E_ERROR,
        'message' => $failure::class . ': ' . $failure->getMessage(),
        'file' => $failure->getFile(),
        'line' => $failure->getLine(),
    ];
    $set('capability_exception', $failure::class . ': ' . $failure->getMessage());
}

$report['errors'] = $errors;
$encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

if (file_put_contents($out, $encoded) === false) {
    fwrite(STDERR, "probe: could not write {$out}\n");
    exit(1);
}

$written = true;
fwrite(STDOUT, "probe_written\n");

function core_install_kind(string $entry, string $autoload, string $loaderSource): string
{
    $entryPointsAtPrefixed = str_contains($entry, "__DIR__ . '/autoload.php'")
        && !str_contains($entry, "__DIR__ . '/vendor/autoload.php'");
    // The generated autoload.php stores the prefix inside a quoted string, so the
    // file contains escaped backslashes. SchemaLoader.php names the same namespace
    // in use statements, which keep a single backslash.
    $prefixedInQuotedString = 'JOOservices\\\\Core\\\\Vendor\\\\Opis\\\\JsonSchema\\\\';
    $prefixedInSource = 'JOOservices\\Core\\Vendor\\Opis\\JsonSchema\\';
    $autoloadIsPrefixed = str_contains($autoload, $prefixedInQuotedString)
        || str_contains($autoload, $prefixedInSource);
    $loaderIsPrefixed = str_contains($loaderSource, $prefixedInSource)
        && !str_contains($loaderSource, 'use Opis\\JsonSchema\\');

    if ($entryPointsAtPrefixed && $autoloadIsPrefixed && $loaderIsPrefixed) {
        return 'prefixed-tree';
    }

    return 'not-prefixed';
}
