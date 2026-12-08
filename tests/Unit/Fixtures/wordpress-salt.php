<?php

declare(strict_types=1);

/**
 * Stands in for wp_salt, which WordPress derives from the installation's own secrets.
 */
function wp_salt(string $scheme = 'auth'): string
{
    $salt = $GLOBALS['joos_salt'] ?? 'default';

    return is_string($salt) ? $salt . ':' . $scheme : 'default:' . $scheme;
}
