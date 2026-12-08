<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Settings;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Settings\SettingsWriter;

/**
 * Changes a setting through the WordPress options of the site that is current now.
 *
 * update_option answers false both for a write it refused and for a value that was
 * already stored, and delete_option answers false both for a removal it refused and
 * for an option that was not there. The two are told apart here, because a caller
 * told its write failed when nothing needed writing would retry for ever, and one
 * told that a missing option was removed would believe the site had changed.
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

    public function delete(string $key): bool
    {
        // Absence is the caller's answer to report. A removal the site refuses while
        // the option is still there is a failure, and saying it was absent would hide that.
        if (!$this->holds($key)) {
            return false;
        }

        if (\delete_option($key)) {
            return true;
        }

        throw new ProblemException('joos.setting.not_deleted');
    }

    /**
     * Whether the option is stored. The sentinel is an object no stored value can be,
     * because false is what WordPress answers for a missing option and a value a site
     * can store, and reading those as the same thing would refuse to remove a stored false.
     */
    private function holds(string $key): bool
    {
        $missing = new \stdClass();

        return \get_option($key, $missing) !== $missing;
    }
}
