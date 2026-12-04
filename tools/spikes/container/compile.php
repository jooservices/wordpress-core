<?php

declare(strict_types=1);

/**
 * SPIKE — compile the service graph to one plain PHP container (JOOWP-76 owns this harness).
 *
 * Measurement only. Not the Core kernel.
 *
 * Usage: php compile.php
 * Writes generated/JoosSpikeContainer.php and prints one JSON object.
 */

require __DIR__ . '/vendor/autoload.php';

use Joos\Spike\Container\AbsentPort;
use Joos\Spike\Container\ClockPort;
use Joos\Spike\Container\Greeter;
use Joos\Spike\Container\Heavy;
use Joos\Spike\Container\SystemClock;
use Joos\Spike\Container\Widget;
use Joos\Spike\Container\WidgetFactory;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

$dumpOptions = [
    'class' => 'JoosSpikeContainer',
    'namespace' => 'Joos\\Spike\\Container\\Generated',
    'debug' => false,
    'as_files' => false,
    'build_time' => 0,
];

$outDir = __DIR__ . '/generated';
$outFile = $outDir . '/JoosSpikeContainer.php';
if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
    fwrite(STDERR, "cannot create {$outDir}\n");
    exit(1);
}

$started = hrtime(true);
$builder = new ContainerBuilder();
$loader = new PhpFileLoader($builder, new FileLocator(__DIR__ . '/graph'));
$loader->load('container.php');
$loaded = hrtime(true);
$builder->compile();
$compiled = hrtime(true);
$dumper = new PhpDumper($builder);
$dumped = $dumper->dump($dumpOptions);
if (!is_string($dumped)) {
    fwrite(STDERR, "PhpDumper returned files instead of one string\n");
    exit(1);
}
$dumpDone = hrtime(true);
$written = file_put_contents($outFile, $dumped);
$finished = hrtime(true);
if ($written === false) {
    fwrite(STDERR, "cannot write {$outFile}\n");
    exit(1);
}

$installed = json_decode((string) file_get_contents(__DIR__ . '/vendor/composer/installed.json'), true);
$packages = $installed['packages'] ?? [];
$versions = [];
foreach ($packages as $package) {
    $versions[$package['name']] = $package['version'];
}
ksort($versions);

$interesting = [
    'newLazyGhost',
    'newLazyProxy',
    'createProxy',
    'createLazyGhost',
    'function get',
];
$lines = preg_split("/\r\n|\n|\r/", $dumped) ?: [];
$hits = [];
foreach ($lines as $number => $line) {
    foreach ($interesting as $needle) {
        if (str_contains($line, $needle)) {
            $hits[] = ['line' => $number + 1, 'text' => rtrim($line)];
            break;
        }
    }
}

$serviceIds = [
    ClockPort::class,
    SystemClock::class,
    Greeter::class,
    WidgetFactory::class,
    Widget::class,
    Heavy::class,
];

echo json_encode([
    'php' => PHP_VERSION,
    'php_version_id' => PHP_VERSION_ID,
    'sapi' => PHP_SAPI,
    'xdebug_mode' => ini_get('xdebug.mode'),
    'opcache_enable_cli' => ini_get('opcache.enable_cli'),
    'dump_options' => $dumpOptions,
    'generated_file' => 'generated/JoosSpikeContainer.php',
    'bytes' => filesize($outFile),
    'lines' => count($lines),
    'sha256' => hash_file('sha256', $outFile),
    'load_definitions_ns' => $loaded - $started,
    'container_compile_ns' => $compiled - $loaded,
    'dump_ns' => $dumpDone - $compiled,
    'write_ns' => $finished - $dumpDone,
    'total_ns' => $finished - $started,
    'service_ids' => $serviceIds,
    'absent_id' => AbsentPort::class,
    'versions' => $versions,
    'marker_lines' => $hits,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
