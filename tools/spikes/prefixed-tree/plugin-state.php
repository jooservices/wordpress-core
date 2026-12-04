<?php

declare(strict_types=1);

$port = getenv('JOOS_SITE_PORT');

if (!is_string($port) || $port === '') {
    fwrite(STDERR, "plugin-state: JOOS_SITE_PORT is required\n");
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
exit($plugin !== '' && is_plugin_active($plugin) ? 0 : 1);
