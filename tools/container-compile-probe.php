<?php

/**
 * Proves the compiled container runs in a process where Symfony is unreachable.
 *
 * The structural check only reads the file. A compiled file can pass every one of
 * those checks and still fail to load, because it may name a Symfony class in a
 * method signature or a getter that the check does not see. This registers an
 * autoloader that knows only psr/container and Core's own source — no Composer
 * autoloader, so no Symfony package is reachable — requires the compiled file, and
 * makes it do real work: resolve the services, confirm they are shared and that a
 * missing id throws, and then fail if any Symfony class was loaded.
 *
 * Usage: php tools/container-compile-probe.php [manifest.json] [buildDir]
 * Prints OK and exits 0, or prints the reason and exits 1.
 */

declare(strict_types=1);

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\NotFoundException;
use JOOservices\Core\Http\Problem\ProblemRenderer;

$root = dirname(__DIR__);
$manifest = $argv[1] ?? $root . '/joos-modules.json';
$buildDir = $argv[2] ?? $root . '/build';

spl_autoload_register(static function (string $class) use ($root): void {
    $prefixes = [
        'Psr\\Container\\' => $root . '/vendor/psr/container/src/',
        'JOOservices\\Core\\' => $root . '/src/',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $path = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require $path;
        }

        return;
    }
});

$modules = readModules($manifest);
// The probed file is the build artifact, whose hash is the manifest alone.
$hash = \JOOservices\Core\Container\ContainerHash::compute($modules);
$file = $buildDir . '/container-' . $hash . '.php';

if (!is_file($file)) {
    fwrite(STDERR, sprintf("probe: no compiled container at %s.\n", $file));
    exit(1);
}

require $file;

$container = new \JOOservices\Core\Container\Generated\Container();

$problems = [];

try {
    $registry = $container->get(CapabilityRegistry::class);
    $renderer = $container->get(ProblemRenderer::class);
} catch (Throwable $failure) {
    fwrite(STDERR, sprintf("probe: %s: %s\n", $failure::class, $failure->getMessage()));
    exit(1);
}

if (!$container->has(CapabilityRegistry::class) || !$container->has(ProblemRenderer::class)) {
    $problems[] = 'a registered service is reported as absent';
}

if (!$registry instanceof CapabilityRegistry) {
    $problems[] = 'the resolved capability registry is not a ' . CapabilityRegistry::class;
}

if (!$renderer instanceof ProblemRenderer) {
    $problems[] = 'the resolved problem renderer is not a ' . ProblemRenderer::class;
}

if ($container->get(CapabilityRegistry::class) !== $registry) {
    $problems[] = 'a shared service was constructed twice';
}

if ($container->has('joos.missing')) {
    $problems[] = 'an unknown id is reported as present';
}

try {
    $container->get('joos.missing');
    $problems[] = 'an unknown id did not throw';
} catch (NotFoundException) {
    // Expected.
}

foreach (array_merge(get_declared_classes(), get_declared_interfaces(), get_declared_traits()) as $declared) {
    if (str_starts_with($declared, 'Symfony\\')) {
        $problems[] = 'a Symfony class was loaded: ' . $declared;
        break;
    }
}

if ($problems !== []) {
    foreach ($problems as $problem) {
        fwrite(STDERR, 'probe: ' . $problem . "\n");
    }

    exit(1);
}

fwrite(STDOUT, "probe: OK\n");

/**
 * @return list<array{name: string, version: string}>
 */
function readModules(string $path): array
{
    $json = is_file($path) ? file_get_contents($path) : false;

    if ($json === false) {
        fail(sprintf('%s cannot be read.', $path));
    }

    try {
        $declared = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        fail(sprintf('%s is not valid JSON: %s', $path, $e->getMessage()));
    }

    if (!is_array($declared) || !is_array($declared['modules'] ?? null)) {
        fail(sprintf('%s must declare a "modules" list.', $path));
    }

    $modules = [];

    foreach (array_values($declared['modules']) as $entry) {
        if (!is_array($entry) || !is_string($entry['name'] ?? null) || !is_string($entry['version'] ?? null)) {
            fail(sprintf('%s has a malformed module entry.', $path));
        }

        $modules[] = ['name' => $entry['name'], 'version' => $entry['version']];
    }

    return $modules;
}

function fail(string $message): never
{
    fwrite(STDERR, 'probe: ' . $message . "\n");
    exit(1);
}
