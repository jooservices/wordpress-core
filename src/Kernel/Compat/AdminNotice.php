<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel\Compat;

/**
 * The text an administrator sees when a declared minimum is not met.
 *
 * An empty string means every requirement is met and nothing should be shown.
 */
final class AdminNotice
{
    private const UNREADABLE_WORDPRESS = 'The running WordPress version could not be read.';

    private const PHP_REQUIREMENT = 'JOOservices WordPress Core requires PHP %s or newer. This site is running PHP %s.';

    private const WORDPRESS_REQUIREMENT = 'JOOservices WordPress Core requires WordPress %s or newer. %s';

    private const RUNNING_WORDPRESS = 'This site is running WordPress %s.';

    public function text(VersionGuard $guard): string
    {
        $php = $this->phpSentence($guard);
        $wordpress = $this->wordpressSentence($guard);

        if ($php !== '' && $wordpress !== '') {
            return $php . ' ' . $wordpress;
        }

        if ($php !== '') {
            return $php;
        }

        return $wordpress;
    }

    private function phpSentence(VersionGuard $guard): string
    {
        if ($guard->phpIsSupported()) {
            return '';
        }

        return sprintf(self::PHP_REQUIREMENT, VersionGuard::MINIMUM_PHP, $guard->phpVersion());
    }

    private function wordpressSentence(VersionGuard $guard): string
    {
        if ($guard->wordpressIsSupported()) {
            return '';
        }

        $detail = $this->wordpressDetail($guard->wordpressVersion());

        return sprintf(self::WORDPRESS_REQUIREMENT, VersionGuard::MINIMUM_WORDPRESS, $detail);
    }

    private function wordpressDetail(?string $version): string
    {
        if ($version === null) {
            return self::UNREADABLE_WORDPRESS;
        }

        if ($version === '') {
            return self::UNREADABLE_WORDPRESS;
        }

        return sprintf(self::RUNNING_WORDPRESS, $version);
    }
}
