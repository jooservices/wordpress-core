<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Settings;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Settings\SettingsWriter;

/**
 * Writes a setting through the WordPress options of the site that is current now.
 *
 * update_option answers false both for a write it refused and for a value that was
 * already stored. The two are told apart here, because a caller that is told its write
 * failed when nothing needed writing would retry for ever, and one that is told it
 * succeeded when the option was refused would believe a value that is not there.
 */
final readonly class WordPressSettingsWriter implements SettingsWriter
{
    public function write(string $key, mixed $value): bool
    {
        if (\update_option($key, $value)) {
            return true;
        }

        if (\get_option($key, null) === $value) {
            return false;
        }

        throw new ProblemException('joos.setting.not_written');
    }
}
