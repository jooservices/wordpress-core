<?php

declare(strict_types=1);

$out = $argv[1] ?? '';
$image = $argv[2] ?? '';
$imageId = $argv[3] ?? '';
$wpcliPhp = $argv[4] ?? '';
$wpcliImage = $argv[5] ?? '';
$phpCli = $argv[6] ?? '';
$prefixedFiles = $argv[7] ?? '';

if ($out === '' || $image === '' || $imageId === '' || $wpcliPhp === '' || $wpcliImage === '' || $phpCli === '') {
    fwrite(STDERR, "write-meta: missing arguments\n");
    exit(1);
}

$encoded = json_encode([
    'measured_at' => date(DATE_ATOM),
    'wp_image' => $image,
    'wp_image_id' => $imageId,
    'wpcli_php' => $wpcliPhp,
    'wpcli_image' => $wpcliImage,
    'php_cli' => $phpCli,
    'prefixed_files' => (int) $prefixedFiles,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

if (file_put_contents($out, $encoded) === false) {
    fwrite(STDERR, "write-meta: could not write {$out}\n");
    exit(1);
}

echo "meta_written\n";
