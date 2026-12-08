<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use JsonException;

/**
 * The modules joos-modules.json declares.
 *
 * That file is the part of the container hash a build can see, before any site
 * has activated a module. A file that cannot be trusted yields null, and the
 * loader then ignores every artifact rather than guess which one belongs.
 */
final class DeclaredModules
{
    /**
     * Null when the file is missing or cannot be trusted as a module list, so the
     * loader ignores every artifact instead of guessing which one belongs.
     *
     * @return list<array{name: string, version: string}>|null
     */
    public static function read(string $path): ?array
    {
        $json = is_file($path) ? file_get_contents($path) : false;

        if ($json === false) {
            return null;
        }

        try {
            $declared = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($declared) || !is_array($declared['modules'] ?? null)) {
            return null;
        }

        $entries = array_values($declared['modules']);

        if ($entries === []) {
            return null;
        }

        $modules = [];

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                return null;
            }

            $name = $entry['name'] ?? null;
            $version = $entry['version'] ?? null;

            if (!is_string($name) || trim($name) === '' || !is_string($version) || trim($version) === '') {
                return null;
            }

            $modules[] = ['name' => $name, 'version' => $version];
        }

        return $modules;
    }
}
