<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

/**
 * What the JavaScript build says about the bundle it wrote: the WordPress script handles
 * the bundle needs loaded first, and a version that changes when the bundle does.
 *
 * It is the build that knows the dependencies, because it is the build that decided which
 * imports stay outside the bundle. Reading its file is how the page loads the packages
 * the bundle expects; a list written here by hand would drift from the imports.
 */
final readonly class AssetManifest
{
    /**
     * @param list<string> $dependencies
     */
    private function __construct(
        public array $dependencies,
        public string $version,
    ) {
    }

    /**
     * The manifest at a path, or null when there is none or it is not what the build writes.
     * A file that cannot be trusted is no manifest: enqueueing with a guessed list would
     * load the script before the packages it needs and fail in the browser, silently.
     */
    public static function read(string $path): ?self
    {
        if (!is_file($path)) {
            return null;
        }

        $contents = require $path;

        if (!is_array($contents)) {
            return null;
        }

        $dependencies = $contents['dependencies'] ?? null;
        $version = $contents['version'] ?? null;

        if (!is_array($dependencies) || !array_is_list($dependencies) || !is_string($version) || $version === '') {
            return null;
        }

        $handles = [];

        foreach ($dependencies as $handle) {
            if (!is_string($handle)) {
                return null;
            }

            $handles[] = $handle;
        }

        return new self($handles, $version);
    }
}
