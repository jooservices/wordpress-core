<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

/**
 * Reads one stored setting.
 *
 * The port answers the stored value or null for a key that has none, and knows
 * nothing about which keys a caller may ask for: that is the allowlist's job, and
 * keeping the two apart is what lets a reader be swapped without changing what is
 * exposed.
 */
interface SettingsReader
{
    public function read(string $key): mixed;
}
