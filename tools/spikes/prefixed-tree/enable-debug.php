<?php

declare(strict_types=1);

/**
 * Turns on WP_DEBUG and WP_DEBUG_DISPLAY in the disposable site's wp-config.php.
 * The official image writes one WP_DEBUG line. Replacing that line keeps a single definition.
 */

$path = $argv[1] ?? '/var/www/html/wp-config.php';
$source = file_get_contents($path);

if ($source === false) {
    fwrite(STDERR, "enable-debug: could not read {$path}\n");
    exit(1);
}

$needle = "define( 'WP_DEBUG', !!getenv_docker('WORDPRESS_DEBUG', '') );";
$replacement = <<<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_MEMORY_LIMIT', '256M' );
define( 'WP_MAX_MEMORY_LIMIT', '512M' );
define( 'DISABLE_WP_CRON', true );
PHP;

if (str_contains($source, "define( 'WP_DEBUG', true );") && str_contains($source, "define( 'WP_DEBUG_DISPLAY', true );")) {
    echo "debug_already_set\n";
    exit(0);
}

$count = 0;
$updated = str_replace($needle, $replacement, $source, $count);

if ($count !== 1) {
    fwrite(STDERR, "enable-debug: the image's WP_DEBUG line was not found once\n");
    exit(1);
}

if (file_put_contents($path, $updated) === false) {
    fwrite(STDERR, "enable-debug: could not write {$path}\n");
    exit(1);
}

echo "debug_defines_written\n";
