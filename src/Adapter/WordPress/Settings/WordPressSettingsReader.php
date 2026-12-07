<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Settings;

use JOOservices\Core\Settings\SettingsReader;

/**
 * Reads a setting from the WordPress options of the site that is current now.
 *
 * The default is null rather than false, which is what get_option answers for a
 * missing option, so a caller can tell "no such setting" from a stored false.
 */
final readonly class WordPressSettingsReader implements SettingsReader
{
    public function read(string $key): mixed
    {
        return \get_option($key, null);
    }
}
