<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

/**
 * Writes one stored setting.
 *
 * It is a port of its own rather than a method on the reader, because a caller that
 * may only read should be given something that can only read. It knows nothing about
 * which keys may be written: that stays the allowlist's job.
 */
interface SettingsWriter
{
    /**
     * Stores the value and answers whether the stored value changed. A write that
     * stores what was already there changed nothing, which is not a failure.
     */
    public function write(string $key, mixed $value): bool;

    /**
     * Removes the stored setting and answers whether there was one to remove. A key
     * the site does not hold answers false, which is the absence itself and not a
     * failure of the removal.
     */
    public function delete(string $key): bool;
}
