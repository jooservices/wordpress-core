<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress;

/**
 * Reads the PHP and WordPress versions of the process that loaded the plugin.
 */
final class RuntimeVersions
{
    public function phpVersionId(): int
    {
        return PHP_VERSION_ID;
    }

    public function phpVersion(): string
    {
        return PHP_VERSION;
    }

    public function wordpressVersion(): ?string
    {
        if (!array_key_exists('wp_version', $GLOBALS)) {
            return null;
        }

        $version = $GLOBALS['wp_version'];

        if (!is_string($version) || $version === '') {
            return null;
        }

        return $version;
    }
}
