<?php

declare(strict_types=1);

/**
 * Writes the installed plugin entry. The prefixed tree ships autoload.php at its root.
 * jooservices-core.php in the repository keeps requiring Composer's vendor/autoload.php,
 * which is the development checkout. Only this installed copy is rewritten.
 */

$sourcePath = $argv[1] ?? '';
$destPath = $argv[2] ?? '';

if ($sourcePath === '' || $destPath === '') {
    fwrite(STDERR, "prepare-bootstrap: usage: prepare-bootstrap.php <source> <dest>\n");
    exit(1);
}

$source = file_get_contents($sourcePath);

if ($source === false) {
    fwrite(STDERR, "prepare-bootstrap: could not read {$sourcePath}\n");
    exit(1);
}

$needle = "\$autoload = __DIR__ . '/vendor/autoload.php';";
$replacement = "\$autoload = __DIR__ . '/autoload.php';";
$count = 0;
$updated = str_replace($needle, $replacement, $source, $count);

if ($count !== 1) {
    fwrite(STDERR, "prepare-bootstrap: the autoload line was not found once\n");
    exit(1);
}

if (str_contains($updated, $needle)) {
    fwrite(STDERR, "prepare-bootstrap: the Composer autoload path is still present\n");
    exit(1);
}

if (file_put_contents($destPath, $updated) === false) {
    fwrite(STDERR, "prepare-bootstrap: could not write {$destPath}\n");
    exit(1);
}

echo "bootstrap_written\n";
