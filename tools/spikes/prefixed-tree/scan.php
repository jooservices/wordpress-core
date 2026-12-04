<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

use RuntimeException;

/**
 * @param list<string> $packageNames
 * @return array{
 *     php_files: int,
 *     classes: array<string, string>,
 *     functions: array<string, string>,
 *     namespaces: list<string>,
 *     packages: array<string, array{
 *         shipped: bool,
 *         versions: list<string>,
 *         namespaces: list<string>,
 *         mentions: list<array{file: string, constraint: string}>
 *     }>
 * }
 */
function scan_tree(string $directory, array $packageNames): array
{
    if (!is_dir($directory)) {
        throw new RuntimeException('scan_tree: directory does not exist: ' . $directory);
    }

    $classes = [];
    $functions = [];
    $namespaces = [];
    $phpFiles = 0;
    $state = [];

    foreach ($packageNames as $name) {
        $state[$name] = [
            'versions' => [],
            'mentions' => [],
            'directory' => false,
        ];
    }

    $stack = [$directory];

    while ($stack !== []) {
        $current = array_pop($stack);
        $items = scandir($current);

        if ($items === false) {
            throw new RuntimeException('scan_tree: could not read ' . $current);
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $current . '/' . $item;
            $relative = ltrim(substr($path, strlen($directory)), '/');

            if (is_dir($path)) {
                if (in_array($item, ['node_modules', '.git', 'tests', 'Tests'], true)) {
                    continue;
                }

                note_package_directory($state, $packageNames, $relative);
                $stack[] = $path;
                continue;
            }

            if (in_array($item, ['composer.json', 'composer.lock', 'installed.json'], true)) {
                absorb_json_packages($state, $packageNames, $relative, $path);
                continue;
            }

            if ($item === 'installed.php') {
                absorb_installed_php($state, $packageNames, $path);
                continue;
            }

            if (!str_ends_with($item, '.php')) {
                continue;
            }

            $phpFiles++;
            $parsed = parse_php_file($path);

            foreach ($parsed['classes'] as $class) {
                $classes[$class] ??= $relative;
            }

            foreach ($parsed['functions'] as $function) {
                $functions[$function] ??= $relative;
            }

            foreach ($parsed['namespaces'] as $namespace) {
                $namespaces[$namespace] = true;
            }

            if (getenv('JOOS_SCAN_PROGRESS') === '1' && $phpFiles % 2000 === 0) {
                fwrite(STDERR, 'scan_tree: ' . $phpFiles . ' php files in ' . $directory . "\n");
            }
        }
    }

    $namespaceList = array_keys($namespaces);
    sort($namespaceList);
    $packages = [];

    foreach ($packageNames as $name) {
        $matched = [];
        $suffix = package_namespace($name);

        foreach ($namespaceList as $namespace) {
            if (namespace_belongs_to_package($namespace, $suffix)) {
                $matched[] = $namespace;
            }
        }

        $versions = array_values(array_unique($state[$name]['versions']));
        sort($versions);
        $packages[$name] = [
            'shipped' => $versions !== [] || $matched !== [] || $state[$name]['directory'],
            'versions' => $versions,
            'namespaces' => $matched,
            'mentions' => $state[$name]['mentions'],
        ];
    }

    return [
        'php_files' => $phpFiles,
        'classes' => $classes,
        'functions' => $functions,
        'namespaces' => $namespaceList,
        'packages' => $packages,
    ];
}

/**
 * @param array{classes: array<string, string>, functions: array<string, string>} $core
 * @param array<string, array{classes: array<string, string>, functions: array<string, string>}> $others
 * @return list<array{kind: string, name: string, locations: array<string, string>}>
 */
function collisions_between(string $coreName, array $core, array $others): array
{
    $found = [];

    foreach (['class' => 'classes', 'function' => 'functions'] as $kind => $key) {
        foreach ($core[$key] as $name => $coreFile) {
            $locations = [$coreName => $coreFile];

            foreach ($others as $plugin => $scan) {
                if (isset($scan[$key][$name])) {
                    $locations[$plugin] = $scan[$key][$name];
                }
            }

            if (count($locations) > 1) {
                $found[] = [
                    'kind' => $kind,
                    'name' => $name,
                    'locations' => $locations,
                ];
            }
        }
    }

    usort(
        $found,
        static fn (array $left, array $right): int => [$left['kind'], $left['name']] <=> [$right['kind'], $right['name']],
    );

    return $found;
}

/**
 * @param array{classes: array<string, string>, functions: array<string, string>} $leftScan
 * @param array{classes: array<string, string>, functions: array<string, string>} $rightScan
 * @return array{total: int, items: list<array{kind: string, name: string, locations: array<string, string>}>}
 */
function neighbour_overlaps(array $leftScan, array $rightScan, string $left, string $right): array
{
    $found = [];

    foreach (['class' => 'classes', 'function' => 'functions'] as $kind => $key) {
        foreach ($leftScan[$key] as $name => $leftFile) {
            if (!isset($rightScan[$key][$name])) {
                continue;
            }

            $found[] = [
                'kind' => $kind,
                'name' => $name,
                'locations' => [
                    $left => $leftFile,
                    $right => $rightScan[$key][$name],
                ],
            ];
        }
    }

    usort(
        $found,
        static fn (array $one, array $two): int => [$one['kind'], $one['name']] <=> [$two['kind'], $two['name']],
    );

    return [
        'total' => count($found),
        'items' => array_slice($found, 0, 30),
    ];
}

function package_namespace(string $package): string
{
    $slash = strrpos($package, '/');

    if ($slash === false) {
        return studly($package);
    }

    return studly(substr($package, 0, $slash)) . '\\' . studly(substr($package, $slash + 1));
}

function namespace_belongs_to_package(string $namespace, string $suffix): bool
{
    return $namespace === $suffix
        || str_starts_with($namespace, $suffix . '\\')
        || str_ends_with($namespace, '\\' . $suffix)
        || str_contains($namespace, '\\' . $suffix . '\\');
}

/**
 * @param array<string, array{versions: list<string>, mentions: list<array{file: string, constraint: string}>, directory: bool}> $state
 * @param list<string> $packageNames
 */
function note_package_directory(array &$state, array $packageNames, string $relative): void
{
    foreach ($packageNames as $name) {
        if ($relative === $name || str_ends_with($relative, '/' . $name)) {
            $state[$name]['directory'] = true;
        }
    }
}

/**
 * @param array<string, array{versions: list<string>, mentions: list<array{file: string, constraint: string}>, directory: bool}> $state
 * @param list<string> $packageNames
 */
function absorb_json_packages(array &$state, array $packageNames, string $relative, string $path): void
{
    $contents = file_get_contents($path);

    if ($contents === false || strlen($contents) > 8000000) {
        return;
    }

    $data = json_decode($contents, true);

    if (!is_array($data)) {
        return;
    }

    if (isset($data['packages']) && is_array($data['packages'])) {
        collect_package_entries($state, $packageNames, $data['packages']);
    }

    if (isset($data['packages-dev']) && is_array($data['packages-dev'])) {
        collect_package_entries($state, $packageNames, $data['packages-dev']);
    }

    if (array_is_list($data)) {
        collect_package_entries($state, $packageNames, $data);
    }

    if (isset($data['name']) && is_string($data['name']) && isset($data['version']) && is_string($data['version'])) {
        foreach ($packageNames as $name) {
            if ($data['name'] === $name) {
                $state[$name]['versions'][] = $data['version'];
            }
        }
    }

    foreach (['require', 'require-dev'] as $section) {
        if (!isset($data[$section]) || !is_array($data[$section])) {
            continue;
        }

        foreach ($packageNames as $name) {
            if (!isset($data[$section][$name]) || !is_string($data[$section][$name])) {
                continue;
            }

            if (count($state[$name]['mentions']) >= 20) {
                continue;
            }

            $state[$name]['mentions'][] = [
                'file' => $relative,
                'constraint' => $data[$section][$name],
            ];
        }
    }
}

/**
 * @param array<string, array{versions: list<string>, mentions: list<array{file: string, constraint: string}>, directory: bool}> $state
 * @param list<string> $packageNames
 * @param list<mixed> $entries
 */
function collect_package_entries(array &$state, array $packageNames, array $entries): void
{
    foreach ($entries as $entry) {
        if (!is_array($entry) || !isset($entry['name'], $entry['version'])) {
            continue;
        }

        if (!is_string($entry['name']) || !is_string($entry['version'])) {
            continue;
        }

        if (!in_array($entry['name'], $packageNames, true)) {
            continue;
        }

        $state[$entry['name']]['versions'][] = $entry['version'];
    }
}

/**
 * @param array<string, array{versions: list<string>, mentions: list<array{file: string, constraint: string}>, directory: bool}> $state
 * @param list<string> $packageNames
 */
function absorb_installed_php(array &$state, array $packageNames, string $path): void
{
    $contents = file_get_contents($path);

    if ($contents === false) {
        return;
    }

    foreach ($packageNames as $name) {
        foreach (["'" . $name . "'", '"' . $name . '"'] as $needle) {
            $offset = 0;

            while (($position = strpos($contents, $needle, $offset)) !== false) {
                $window = substr($contents, $position, 500);
                $nextName = strpos($window, "'name'");
                $nextNameQuoted = strpos($window, '"name"');

                if ($nextNameQuoted !== false && ($nextName === false || $nextNameQuoted < $nextName)) {
                    $nextName = $nextNameQuoted;
                }

                if ($nextName !== false) {
                    $window = substr($window, 0, $nextName);
                }

                if (preg_match("/['\"]version['\"]\\s*=>\\s*['\"]([^'\"]+)['\"]/", $window, $matches) === 1) {
                    $state[$name]['versions'][] = $matches[1];
                }

                $offset = $position + strlen($needle);
            }
        }
    }
}

/**
 * @return array{classes: list<string>, functions: list<string>, namespaces: list<string>}
 */
function parse_php_file(string $path): array
{
    $contents = file_get_contents($path);

    if ($contents === false) {
        throw new RuntimeException('scan_tree: could not read ' . $path);
    }

    $tokens = token_get_all($contents);
    $classes = [];
    $functions = [];
    $namespaces = [];
    $namespace = '';
    $namespaceDepth = null;
    $classDepths = [];
    $brace = 0;
    $count = count($tokens);

    for ($index = 0; $index < $count; $index++) {
        $token = $tokens[$index];

        if ($token === '{') {
            $brace++;
            continue;
        }

        if ($token === '}') {
            $brace--;

            if ($namespaceDepth !== null && $brace < $namespaceDepth) {
                $namespace = '';
                $namespaceDepth = null;
                $classDepths = [];
            }

            while ($classDepths !== [] && $classDepths[array_key_last($classDepths)] > $brace) {
                array_pop($classDepths);
            }

            continue;
        }

        if (!is_array($token)) {
            continue;
        }

        if ($token[0] === T_NAMESPACE) {
            [$namespace, $bracket] = read_namespace($tokens, $index);

            if ($namespace !== '') {
                $namespaces[$namespace] = true;
            }

            $namespaceDepth = $bracket ? $brace + 1 : null;
            continue;
        }

        if (
            $token[0] === T_CLASS
            || $token[0] === T_INTERFACE
            || $token[0] === T_TRAIT
            || $token[0] === T_ENUM
        ) {
            if (is_anonymous_class($tokens, $index)) {
                $classDepths[] = $brace + 1;
                continue;
            }

            $name = read_name($tokens, $index);

            if ($name === null) {
                continue;
            }

            $classes[] = qualify($namespace, $name);
            $classDepths[] = $brace + 1;
            continue;
        }

        if ($token[0] === T_FUNCTION && $classDepths === []) {
            $name = read_name($tokens, $index);

            if ($name === null) {
                continue;
            }

            $functions[] = qualify($namespace, $name);
        }
    }

    return [
        'classes' => $classes,
        'functions' => $functions,
        'namespaces' => array_keys($namespaces),
    ];
}

/**
 * @param list<mixed> $tokens
 * @return array{0: string, 1: bool}
 */
function read_namespace(array $tokens, int $index): array
{
    $count = count($tokens);
    $name = '';
    $bracket = false;

    for ($cursor = $index + 1; $cursor < $count; $cursor++) {
        $token = $tokens[$cursor];

        if (is_array($token)) {
            if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            if (in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR], true)) {
                $name .= $token[1];
                continue;
            }

            break;
        }

        if ($token === '{') {
            $bracket = true;
        }

        break;
    }

    return [ltrim($name, '\\'), $bracket];
}

/**
 * @param list<mixed> $tokens
 */
function read_name(array $tokens, int $index): ?string
{
    $count = count($tokens);
    $name = '';
    $started = false;

    for ($cursor = $index + 1; $cursor < $count; $cursor++) {
        $token = $tokens[$cursor];

        if (is_array($token)) {
            if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                if ($started) {
                    break;
                }

                continue;
            }

            if (in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                $name .= ltrim($token[1], '\\');
                $started = true;
                continue;
            }

            if ($token[0] === T_NS_SEPARATOR && $started) {
                $name .= '\\';
                continue;
            }

            if (
                $token[0] === T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG
                || $token[0] === T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG
            ) {
                continue;
            }

            break;
        }

        if ($token === '&' && !$started) {
            continue;
        }

        break;
    }

    if (!$started || $name === '' || str_ends_with($name, '\\')) {
        return null;
    }

    return $name;
}

/**
 * @param list<mixed> $tokens
 */
function is_anonymous_class(array $tokens, int $index): bool
{
    $skip = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_READONLY, T_ABSTRACT, T_FINAL];

    for ($cursor = $index - 1; $cursor >= 0; $cursor--) {
        $token = $tokens[$cursor];

        if (!is_array($token)) {
            return false;
        }

        if (in_array($token[0], $skip, true)) {
            continue;
        }

        return $token[0] === T_NEW;
    }

    return false;
}

function qualify(string $namespace, string $name): string
{
    if (str_contains($name, '\\')) {
        return ltrim($name, '\\');
    }

    return $namespace === '' ? $name : $namespace . '\\' . $name;
}

function studly(string $value): string
{
    return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $value)));
}
