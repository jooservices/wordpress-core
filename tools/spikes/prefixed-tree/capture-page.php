<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

require __DIR__ . '/diagnostics.php';

/**
 * Turns one fetched page into a JSON result.
 *
 * Usage: capture-page.php <id> <requested-url> <authenticated 0|1> <body> <headers> <status-file> <log> <log-present 0|1> <boot> <out>
 */

$args = array_slice($argv, 1);

if (count($args) !== 10) {
    fwrite(STDERR, "capture-page: expected 10 arguments\n");
    exit(1);
}

[$id, $requested, $authenticated, $bodyPath, $headerPath, $statusPath, $logPath, $logPresent, $bootPath, $out] = $args;
$body = file_get_contents($bodyPath);
$headers = file_get_contents($headerPath);
$status = file_get_contents($statusPath);
$log = is_file($logPath) ? file_get_contents($logPath) : '';
$bootRaw = is_file($bootPath) ? file_get_contents($bootPath) : '';

if ($body === false || $headers === false || $status === false || $log === false) {
    fwrite(STDERR, "capture-page: could not read the fetch files\n");
    exit(1);
}

$lines = preg_split("/\r\n|\n|\r/", trim($status)) ?: [];
$code = isset($lines[0]) ? (int) $lines[0] : 0;
$final = $lines[1] ?? '';
$boot = json_decode($bootRaw === false ? '' : $bootRaw, true);
$hops = preg_match_all('/^HTTP\//m', $headers);

$plugins = [
    'woocommerce/woocommerce.php',
    'wordpress-seo/wp-seo.php',
    'jooservices-core/jooservices-core.php',
];
$containsPlugins = [];

foreach ($plugins as $plugin) {
    $containsPlugins[$plugin] = str_contains($body, $plugin) || str_contains($body, rawurlencode($plugin));
}

$result = [
    'id' => $id,
    'requested_url' => $requested,
    'final_url' => $final,
    'status' => $code,
    'bytes' => strlen($body),
    'redirects' => $hops === false ? 0 : max(0, $hops - 1),
    'authenticated' => $authenticated === '1',
    'kernel' => is_array($boot) ? (string) ($boot['kernel'] ?? 'missing') : 'missing',
    'php' => is_array($boot) ? (string) ($boot['php'] ?? '') : '',
    'sapi' => is_array($boot) ? (string) ($boot['sapi'] ?? '') : '',
    'debug_log' => $log,
    'debug_log_present' => $logPresent === '1',
    'body_diagnostics' => php_diagnostics($body),
    'log_diagnostics' => php_diagnostics($log),
    'contains_title' => str_contains($body, 'Core Integration Test'),
    'contains_wpwrap' => str_contains($body, 'id="wpwrap"') || str_contains($body, "id='wpwrap'"),
    'contains_plugins' => $containsPlugins,
];

$encoded = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

if (file_put_contents($out, $encoded) === false) {
    fwrite(STDERR, "capture-page: could not write {$out}\n");
    exit(1);
}

echo "page_captured {$id}\n";
