<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

require __DIR__ . '/scan.php';

$failures = 0;

$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        fwrite(STDERR, 'scanner-self-test: ' . $message . "\n");
        $failures++;
    }
};

$root = sys_get_temp_dir() . '/joos-scan-self-' . bin2hex(random_bytes(4));
$write = static function (string $path, string $contents) use ($root): void {
    $full = $root . '/' . $path;
    $dir = dirname($full);

    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        fwrite(STDERR, 'scanner-self-test: could not create ' . $dir . "\n");
        exit(1);
    }

    file_put_contents($full, $contents);
};

$write('alpha/a.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace Opis\JsonSchema;

class Validator
{
}

function namespaced_only_in_alpha(): void
{
}
PHP);
$write('alpha/global.php', <<<'PHP'
<?php

declare(strict_types=1);

function joos_global_overlap(): void
{
}
PHP);
$write('alpha/same.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace Spike;

class Same
{
}
PHP);
$write('alpha/method.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace Spike;

class Box
{
    public function open(): void
    {
    }
}

$hidden = new class {
    public function hidden(): void
    {
    }
};
$closure = function (): void {
};
PHP);
$write('alpha/vendor/opis/json-schema/composer.json', '{"name":"opis/json-schema","version":"1.2.3"}');
$write('alpha/composer.json', '{"require":{"opis/string":"^2.0"}}');
$write('beta/b.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace Opis\JsonSchema;

class Validator
{
}
PHP);
$write('core/c.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace JOOservices\Core\Vendor\Opis\JsonSchema;

class Validator
{
}
PHP);
$write('core/string.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace JOOservices\Core\Vendor\Opis\String;

class UnicodeString
{
}
PHP);
$write('core/uri.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace JOOservices\Core\Vendor\Opis\Uri;

class Uri
{
}
PHP);
$write('core/fn.php', <<<'PHP'
<?php

declare(strict_types=1);

function joos_global_overlap(): void
{
}
PHP);
$write('core/same.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace Spike;

class Same
{
}
PHP);
$write('core/own.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace JOOservices\Core;

class Box
{
    public function open(): void
    {
    }
}
PHP);

$packages = ['opis/json-schema', 'opis/string', 'opis/uri'];
$alpha = scan_tree($root . '/alpha', $packages);
$beta = scan_tree($root . '/beta', $packages);
$core = scan_tree($root . '/core', $packages);

$expect($alpha['php_files'] >= 4, 'alpha php files were not scanned, got ' . $alpha['php_files']);
$expect(isset($alpha['classes']['Opis\\JsonSchema\\Validator']), 'unprefixed Opis validator was not recorded');
$expect(isset($alpha['classes']['Spike\\Box']), 'named class Box was not recorded');
$expect(!isset($alpha['functions']['open']) && !isset($alpha['functions']['Spike\\open']), 'a method was recorded as a function');
$expect(!isset($alpha['functions']['hidden']), 'an anonymous class method was recorded as a function');
$expect(isset($alpha['functions']['joos_global_overlap']), 'global function was not recorded');
$expect(
    isset($alpha['functions']['Opis\\JsonSchema\\namespaced_only_in_alpha']),
    'namespaced function was not recorded',
);
$expect(!isset($alpha['classes']['Spike\\Box\\open']), 'a method was recorded as a class');

$expect(
    ($alpha['packages']['opis/json-schema']['shipped'] ?? false) === true,
    'opis/json-schema directory was not treated as shipped',
);
$expect(
    in_array('1.2.3', $alpha['packages']['opis/json-schema']['versions'] ?? [], true),
    'opis/json-schema version 1.2.3 was not read',
);
$expect(
    in_array('Opis\\JsonSchema', $alpha['packages']['opis/json-schema']['namespaces'] ?? [], true),
    'unprefixed Opis\\JsonSchema namespace was not recorded',
);
$expect(
    ($alpha['packages']['opis/string']['shipped'] ?? true) === false,
    'a composer require constraint was treated as a shipped opis/string package',
);
$expect(
    ($alpha['packages']['opis/string']['mentions'][0]['constraint'] ?? '') === '^2.0',
    'opis/string constraint was not recorded',
);
$expect(($alpha['packages']['opis/uri']['shipped'] ?? true) === false, 'opis/uri was reported as shipped');

$expect(
    in_array('JOOservices\\Core\\Vendor\\Opis\\JsonSchema', $core['packages']['opis/json-schema']['namespaces'] ?? [], true),
    'prefixed JsonSchema namespace was not recorded on the core tree',
);
$expect(
    in_array('JOOservices\\Core\\Vendor\\Opis\\String', $core['packages']['opis/string']['namespaces'] ?? [], true),
    'prefixed String namespace was not recorded on the core tree',
);
$expect(
    in_array('JOOservices\\Core\\Vendor\\Opis\\Uri', $core['packages']['opis/uri']['namespaces'] ?? [], true),
    'prefixed Uri namespace was not recorded on the core tree',
);
$unprefixed = array_filter(
    $core['namespaces'],
    static fn (string $namespace): bool => $namespace === 'Opis' || str_starts_with($namespace, 'Opis\\'),
);
$expect($unprefixed === [], 'core tree reported an unprefixed Opis namespace');

$collisions = collisions_between('jooservices-core', $core, [
    'woocommerce' => $alpha,
    'wordpress-seo' => $beta,
]);
$names = array_map(static fn (array $collision): string => $collision['kind'] . ' ' . $collision['name'], $collisions);
sort($names);
$expect(
    $names === ['class Spike\\Same', 'function joos_global_overlap'],
    'collisions were ' . json_encode($names),
);
$same = null;

foreach ($collisions as $collision) {
    if ($collision['name'] === 'Spike\\Same') {
        $same = $collision;
    }
}

$expect(
    $same !== null && isset($same['locations']['jooservices-core'], $same['locations']['woocommerce']),
    'Spike\\Same collision did not name both plugins',
);
$expect(
    !in_array('class Opis\\JsonSchema\\Validator', $names, true),
    'prefixed and unprefixed Opis validators were treated as the same class',
);

$neighbours = neighbour_overlaps($alpha, $beta, 'woocommerce', 'wordpress-seo');
$neighbourNames = array_map(
    static fn (array $collision): string => $collision['kind'] . ' ' . $collision['name'],
    $neighbours['items'],
);
$expect($neighbours['total'] === 1, 'neighbour total was ' . $neighbours['total']);
$expect(
    $neighbourNames === ['class Opis\\JsonSchema\\Validator'],
    'neighbour overlaps were ' . json_encode($neighbourNames),
);

$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path)) {
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $remove($path . '/' . $item);
        }

        rmdir($path);

        return;
    }

    if (is_file($path)) {
        unlink($path);
    }
};
$remove($root);

if ($failures > 0) {
    fwrite(STDERR, 'scanner-self-test: ' . $failures . " failure(s)\n");
    exit(1);
}

fwrite(STDOUT, "scanner-self-test: ok\n");
