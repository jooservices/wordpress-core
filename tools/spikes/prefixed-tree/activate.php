<?php

declare(strict_types=1);

/**
 * Activates one plugin inside the disposable site's PHP, not the wp-cli image.
 * Usage: php activate.php <plugin-basename>
 */

$port = getenv('JOOS_SITE_PORT');

if (!is_string($port) || $port === '') {
    fwrite(STDERR, "activate: JOOS_SITE_PORT is required\n");
    exit(1);
}

$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $port;
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = $port;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/wp-admin/plugins.php';

require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$plugin = $argv[1] ?? '';

if ($plugin === '' || !str_contains($plugin, '/')) {
    fwrite(STDERR, "activate: plugin basename is required\n");
    exit(1);
}

if (!is_plugin_active($plugin)) {
    $result = activate_plugin($plugin);

    if (is_wp_error($result)) {
        fwrite(STDERR, $result->get_error_message() . "\n");
        exit(1);
    }
}

echo is_plugin_active($plugin) ? "active\n" : "inactive\n";
