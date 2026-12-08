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

// Stay inline, ahead of the autoloader: this file must parse and return on PHP 8.2
// without loading src/. 80300 is VersionGuard::MINIMUM_PHP_ID.
if (PHP_VERSION_ID < 80300) {
    if (function_exists('add_action')) {
        add_action(
            'admin_notices',
            static function (): void {
                if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
                    return;
                }

                $message = 'JOOservices WordPress Core requires PHP 8.3.0 or newer. This site is running PHP '
                    . PHP_VERSION
                    . '.';

                echo '<div class="notice notice-error"><p>'
                    . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</p></div>';
            },
        );
    }

    return;
}

$autoload = __DIR__ . '/vendor/autoload.php';

// Without the autoloader no Core class can be loaded, the guard below included, so
// there is nothing to boot: registering the hook would fatal when it fires.
if (!is_file($autoload)) {
    return;
}

require_once $autoload;

$versions = new \JOOservices\Core\Adapter\WordPress\RuntimeVersions();
$guard = new \JOOservices\Core\Kernel\Compat\VersionGuard(
    $versions->phpVersionId(),
    $versions->phpVersion(),
    $versions->wordpressVersion(),
);

if (!$guard->isSupported()) {
    $notice = new \JOOservices\Core\Kernel\Compat\AdminNotice();
    $renderer = new \JOOservices\Core\Adapter\WordPress\AdminNoticeRenderer();
    $renderer->render($notice->text($guard));

    return;
}

add_action('plugins_loaded', static function (): void {
    // The hash has to see the active modules before the kernel picks an artifact,
    // and register_modules can fire only once, so collection runs ahead of boot.
    // The bootstrap test stubs add_action alone; skip the collection there.
    if (function_exists('do_action') && function_exists('did_action')) {
        \JOOservices\Core\Adapter\WordPress\Module\WordPressModuleCatalog::collect();
    }

    \JOOservices\Core\Kernel\Kernel::boot();
}, 0);
