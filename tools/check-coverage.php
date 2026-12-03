<?php

/**
 * Fail unless every source file in a Clover report has 100 percent line and branch coverage.
 *
 * Usage: php tools/check-coverage.php <clover.xml>
 *
 * Branch coverage is the `conditionals` metric, which only Xdebug produces; pcov
 * reports lines alone. The Makefile refuses to generate a report without a driver
 * that supports path coverage, so a report reaching this script always carries both.
 */

declare(strict_types=1);

$path = $argv[1] ?? '';

if ($path === '' || !is_file($path)) {
    fwrite(STDERR, "check-coverage: no Clover report at " . ($path === '' ? '<missing argument>' : $path) . ".\n");
    exit(1);
}

$report = simplexml_load_file($path);

if ($report === false) {
    fwrite(STDERR, "check-coverage: $path is not readable XML.\n");
    exit(1);
}

$files = $report->xpath('//file');

if ($files === false || $files === []) {
    fwrite(STDERR, "check-coverage: $path contains no source file.\n");
    exit(1);
}

$failed = [];

foreach ($files as $file) {
    $metrics = $file->metrics;

    if ($metrics === null) {
        $failed[] = (string) $file['name'] . ' has no metrics';
        continue;
    }

    $statements = (int) $metrics['statements'];
    $covered = (int) $metrics['coveredstatements'];
    $conditionals = (int) $metrics['conditionals'];
    $coveredConditionals = (int) $metrics['coveredconditionals'];

    if ($statements !== $covered) {
        $failed[] = sprintf('%s lines %d/%d', (string) $file['name'], $covered, $statements);
    }

    if ($conditionals !== $coveredConditionals) {
        $failed[] = sprintf('%s branches %d/%d', (string) $file['name'], $coveredConditionals, $conditionals);
    }
}

if ($failed !== []) {
    fwrite(STDERR, "check-coverage: below 100 percent:\n  " . implode("\n  ", $failed) . "\n");
    exit(1);
}

printf("100 percent line and branch coverage for %d source file(s).\n", count($files));
