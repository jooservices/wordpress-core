<?php

/**
 * Proves a prefixed tree still works, in a process where nothing else is loaded.
 *
 * The structural checks only read the files. A tree can pass every one of them and
 * still be unusable, because a package may name a class in a string literal, or a
 * resource it loads at runtime may have been left behind. This loads the tree's own
 * standalone autoloader, nothing else, and makes it do real work: compile a schema
 * that references a second file relatively, validate a conforming and a failing
 * document, and confirm the unprefixed package was never loaded. The failing
 * document is a multibyte string under minLength, so opis/string is exercised too,
 * through UnicodeString::getStringLength(). Its res/ case-folding maps are included
 * lazily and no schema keyword Core uses reaches them, so they are not covered here.
 *
 * Usage: php tools/vendor-prefix-probe.php <tree>
 * Prints OK and exits 0, or prints the reason and exits 1.
 */

declare(strict_types=1);

$tree = $argv[1] ?? '';
$autoload = $tree . '/autoload.php';

if (!is_file($autoload)) {
    fwrite(STDERR, sprintf("probe: no autoloader at %s.\n", $autoload));
    exit(1);
}

require $autoload;

$directory = sys_get_temp_dir() . '/joos-prefix-probe-' . bin2hex(random_bytes(6));

if (!mkdir($directory, 0700)) {
    fwrite(STDERR, "probe: could not create a schema directory.\n");
    exit(1);
}

file_put_contents(
    $directory . '/person.json',
    '{"type":"object","properties":{"home":{"$ref":"address.json"}},"required":["home"]}',
);
file_put_contents(
    $directory . '/address.json',
    '{"type":"object","properties":{"zip":{"type":"string","pattern":"^[0-9]{5}$"},'
    . '"city":{"type":"string","minLength":4}},"required":["zip"]}',
);

try {
    $loader = new JOOservices\Core\Capability\Schema\SchemaLoader('https://joos.test/schemas/', $directory);
    $validator = new JOOservices\Core\Capability\Schema\SchemaValidator($loader);
    $schema = $loader->load('person.json');

    // 'Hà Nội' is six characters and nine bytes: a byte count would pass minLength 4
    // either way, so the clean case proves the multibyte length is read, and the
    // failing case proves a short one is caught.
    $clean = $validator->validate(
        (object) ['home' => (object) ['zip' => '12345', 'city' => 'Hà Nội']],
        $schema,
    );
    $failing = $validator->validate(
        (object) ['home' => (object) ['zip' => '12345', 'city' => 'Hà']],
        $schema,
    );
} catch (Throwable $failure) {
    fwrite(STDERR, sprintf("probe: %s: %s\n", $failure::class, $failure->getMessage()));
    exit(1);
}

$problems = [];

if (!str_starts_with($schema::class, 'JOOservices\\Core\\Vendor\\Opis\\')) {
    $problems[] = 'the compiled schema is ' . $schema::class . ', not a prefixed class';
}

if ($clean !== []) {
    $problems[] = 'a conforming document reported ' . count($clean) . ' violation(s)';
}

if (count($failing) !== 1 || $failing[0]->pointer !== '/home/city') {
    $problems[] = 'a failing document did not report exactly one violation at /home/city';
}

if (class_exists('Opis\\JsonSchema\\Validator', false)) {
    $problems[] = 'the unprefixed Opis package was loaded';
}

array_map('unlink', glob($directory . '/*.json') ?: []);
rmdir($directory);

if ($problems !== []) {
    foreach ($problems as $problem) {
        fwrite(STDERR, 'probe: ' . $problem . "\n");
    }

    exit(1);
}

fwrite(STDOUT, "probe: OK\n");
