<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use InvalidArgumentException;

/**
 * The running Core version is the plugin header, not a second literal.
 *
 * WordPress reads a plugin header from the first 8KB of the plugin file. This
 * reader does the same, so the version compared with a module's Core range is
 * the version WordPress reports for jooservices-core.php.
 */
final class CoreVersion
{
    private const HEADER_BYTES = 8192;

    public static function fromPluginHeader(string $pluginFile): string
    {
        $contents = @file_get_contents($pluginFile, false, null, 0, self::HEADER_BYTES);

        if ($contents === false) {
            throw new InvalidArgumentException(sprintf('Plugin header "%s" could not be read.', $pluginFile));
        }

        if (preg_match('/^[ \t\/*#@]*Version:[ \t]*(.*)$/mi', $contents, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Plugin header "%s" does not declare Version.', $pluginFile));
        }

        $version = trim($matches[1]);

        try {
            SemVer::parse($version);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException(
                sprintf(
                    'Plugin header "%s" declares Version "%s", which is not a Core version.',
                    $pluginFile,
                    $version,
                ),
                0,
                $exception,
            );
        }

        return $version;
    }
}
