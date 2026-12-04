<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel\Compat;

/**
 * Reports whether the running PHP and WordPress meet the versions this package declares.
 *
 * The values are passed in so this class can be tested with no WordPress loaded.
 * The plugin file still compares PHP_VERSION_ID with MINIMUM_PHP_ID before the
 * autoloader, because this file must not be loaded on PHP 8.2.
 */
final class VersionGuard
{
    public const MINIMUM_PHP = '8.3.0';

    public const MINIMUM_PHP_ID = 80300;

    public const MINIMUM_WORDPRESS = '6.9';

    public function __construct(
        private int $phpVersionId,
        private string $phpVersion,
        private ?string $wordpressVersion,
    ) {
    }

    public function phpVersionId(): int
    {
        return $this->phpVersionId;
    }

    public function phpVersion(): string
    {
        return $this->phpVersion;
    }

    public function wordpressVersion(): ?string
    {
        return $this->wordpressVersion;
    }

    public function phpIsSupported(): bool
    {
        return $this->phpVersionId >= self::MINIMUM_PHP_ID;
    }

    public function wordpressIsSupported(): bool
    {
        $version = $this->wordpressVersion;

        if ($version === null || $version === '') {
            return false;
        }

        return version_compare($version, self::MINIMUM_WORDPRESS, '>=');
    }

    public function isSupported(): bool
    {
        return $this->phpIsSupported() && $this->wordpressIsSupported();
    }
}
