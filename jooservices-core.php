<?php

/**
 * Plugin Name: JOOservices WordPress Core
 * Description: A PHP framework that standardises developer-facing contracts inside WordPress.
 * Version: 0.1.0
 * Author: Viet Vu
 * License: MIT
 * Requires PHP: 8.3
 * Requires at least: 6.9
 * Text Domain: jooservices-core
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (PHP_VERSION_ID < 80300) {
    return;
}

global $wp_version;

if (!is_string($wp_version) || version_compare($wp_version, '6.9', '<')) {
    return;
}

$autoload = __DIR__ . '/vendor/autoload.php';

if (is_file($autoload)) {
    require_once $autoload;
}

add_action('plugins_loaded', [\JOOservices\Core\Kernel\Kernel::class, 'boot'], 0);
