<?php

declare(strict_types=1);

/**
 * SPIKE — load the generated container and resolve every service (JOOWP-76 owns this harness).
 *
 * Measurement only. Not the Core kernel.
 *
 * Usage:
 *   php resolve.php --runtime=full
 *   php resolve.php --runtime=psr
 *
 * full loads vendor/autoload.php (compile-time packages are visible).
 * psr loads only the psr/container interfaces plus graph/Graph.php.
 * Prints one JSON object. Exit 0 when the JSON was written, including a failed resolve.
 */

require __DIR__ . '/graph/Graph.php';

use Joos\Spike\Container\AbsentPort;
use Joos\Spike\Container\ClockPort;
use Joos\Spike\Container\Generated\JoosSpikeContainer;
use Joos\Spike\Container\Greeter;
use Joos\Spike\Container\Heavy;
use Joos\Spike\Container\SystemClock;
use Joos\Spike\Container\Widget;
use Joos\Spike\Container\WidgetFactory;

$runtime = 'full';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--runtime=')) {
        $runtime = substr($arg, strlen('--runtime='));
    }
}
if (!in_array($runtime, ['full', 'psr'], true)) {
    fwrite(STDERR, "runtime must be full or psr\n");
    exit(1);
}

$generated = __DIR__ . '/generated/JoosSpikeContainer.php';
$psrFiles = [
    __DIR__ . '/vendor/psr/container/src/ContainerExceptionInterface.php',
    __DIR__ . '/vendor/psr/container/src/NotFoundExceptionInterface.php',
    __DIR__ . '/vendor/psr/container/src/ContainerInterface.php',
];

if ($runtime === 'full') {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        fwrite(STDERR, "missing {$autoload}\n");
        exit(1);
    }
    require $autoload;
} else {
    foreach ($psrFiles as $file) {
        if (!is_file($file)) {
            fwrite(STDERR, "missing {$file}\n");
            exit(1);
        }
        require $file;
    }
}

$ids = [
    ClockPort::class,
    SystemClock::class,
    Greeter::class,
    WidgetFactory::class,
    Widget::class,
    Heavy::class,
];

$result = [
    'php' => PHP_VERSION,
    'php_version_id' => PHP_VERSION_ID,
    'sapi' => PHP_SAPI,
    'xdebug_mode' => ini_get('xdebug.mode'),
    'opcache_enable_cli' => ini_get('opcache.enable_cli'),
    'runtime' => $runtime,
    'ok' => false,
];

Heavy::$constructed = 0;
$loadError = null;
$container = null;
$got = [];
$started = hrtime(true);
try {
    require $generated;
    $container = new JoosSpikeContainer();
    foreach ($ids as $id) {
        $got[$id] = $container->get($id);
    }
    $result['load_resolve_ns'] = hrtime(true) - $started;
} catch (Throwable $error) {
    $result['load_resolve_ns'] = hrtime(true) - $started;
    $loadError = $error;
}

if ($loadError !== null) {
    $result['phase'] = $container === null ? 'load' : 'resolve';
    $result['error_class'] = $loadError::class;
    $result['error_message'] = $loadError->getMessage();
    $result['error_file'] = $loadError->getFile();
    $result['error_line'] = $loadError->getLine();
    $resolved = [];
    foreach ($got as $id => $service) {
        $resolved[$id] = $service::class;
    }
    $result['resolved_before_error'] = $resolved;
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    exit(0);
}

$afterGet = Heavy::$constructed;
$heavy = $got[Heavy::class];
$weight = $heavy->weight();
$afterUse = Heavy::$constructed;
$greeter = $got[Greeter::class];
$described = $greeter->describe();
$widget = $got[Widget::class];

$checks = [];
$fail = static function (string $message) use (&$checks): void {
    $checks[] = $message;
};

if (!$got[ClockPort::class] instanceof ClockPort) {
    $fail('ClockPort get() is not a ClockPort');
}
if (!$got[ClockPort::class] instanceof SystemClock) {
    $fail('ClockPort is not bound to SystemClock');
}
if ($got[ClockPort::class] !== $got[SystemClock::class]) {
    $fail('ClockPort and SystemClock are not the same shared instance');
}
if (!$greeter instanceof Greeter) {
    $fail('Greeter type');
}
if ($described['clock'] !== 'system-clock') {
    $fail('constructor injection did not call SystemClock');
}
if ($described['absent'] !== null) {
    $fail('optional AbsentPort was not null');
}
if ($described['site_name'] !== 'joos-spike') {
    $fail('scalar parameter joos.site_name was ' . $described['site_name']);
}
if ($container->has(AbsentPort::class)) {
    $fail('AbsentPort is registered');
}
if (!$got[WidgetFactory::class] instanceof WidgetFactory) {
    $fail('WidgetFactory type');
}
if (!$widget instanceof Widget) {
    $fail('factory service did not return a Widget');
}
if ($widget->label !== 'spike-widget') {
    $fail('factory argument was ' . $widget->label);
}
if (!$heavy instanceof Heavy) {
    $fail('Heavy type');
}
if ($afterGet !== 0) {
    $fail('Heavy constructor ran during get(); constructed=' . $afterGet);
}
if ($afterUse !== 1 || $weight !== 'heavy:system-clock') {
    $fail('Heavy use constructed=' . $afterUse . ' weight=' . $weight);
}

$vendorFiles = [];
foreach (get_included_files() as $file) {
    $marker = '/vendor/';
    $pos = strpos($file, $marker);
    if ($pos === false) {
        continue;
    }
    $vendorFiles[] = substr($file, $pos + strlen($marker));
}

$result['ok'] = $checks === [];
$result['checks'] = $checks;
$result['describe'] = $described;
$result['widget_label'] = $widget->label;
$result['heavy_class'] = $heavy::class;
$result['heavy_constructed_after_get'] = $afterGet;
$result['heavy_constructed_after_use'] = $afterUse;
$result['heavy_weight'] = $weight;
$result['absent_registered'] = $container->has(AbsentPort::class);
$result['vendor_files'] = $vendorFiles;

echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
