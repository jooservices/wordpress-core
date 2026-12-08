<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Container\ServiceDefinition;
use JsonException;
use stdClass;
use Throwable;

/**
 * The modules collected for this request, kept where the kernel can hash them
 * before it chooses a container.
 *
 * The boot entry cannot take the list: WordPress would fill that parameter with
 * the hook argument. The catalog remembers the registry here, and the boot reads
 * it back instead of firing the hook a second time.
 */
final class ActiveModuleSet
{
    private static ?ModuleRegistry $registry = null;

    /**
     * Stores the registry the catalog collected, where the hash and the boot can read it.
     */
    public static function remember(ModuleRegistry $registry): void
    {
        self::$registry = $registry;
    }

    /**
     * The boot reads this so the hook is not fired a second time. Null means nothing
     * collected yet, and the boot collects for itself.
     */
    public static function registry(): ?ModuleRegistry
    {
        return self::$registry;
    }

    /**
     * Drops the set. A request starts empty; a process that collects twice, as
     * the test suite does, has to drop the first set or the next boot would
     * hash modules that are no longer active.
     */
    public static function forget(): void
    {
        self::$registry = null;
    }

    /**
     * Key and version of every registered module whose manifest names both.
     * A module that does not is not active, and it must not change the hash.
     *
     * @return list<array{key: string, version: string}>
     */
    public static function identities(): array
    {
        $identities = [];

        foreach (self::registrations() as $registration) {
            $identity = self::identity($registration);

            if ($identity === null) {
                continue;
            }

            $identities[] = $identity;
        }

        return $identities;
    }

    /**
     * Services the active modules add. A module with no usable identity adds
     * none, so the graph cannot grow while the hash stays the same.
     *
     * @return list<ServiceDefinition>
     */
    public static function services(): array
    {
        $services = [];

        foreach (self::registrations() as $registration) {
            if (self::identity($registration) === null) {
                continue;
            }

            foreach (self::readServices($registration->manifestFile) as $service) {
                $services[] = $service;
            }
        }

        return $services;
    }

    /**
     * @return list<ModuleRegistration>
     */
    private static function registrations(): array
    {
        return self::$registry === null ? [] : self::$registry->all();
    }

    /**
     * @return array{key: string, version: string}|null
     */
    private static function identity(ModuleRegistration $registration): ?array
    {
        $decoded = self::decode($registration->manifestFile);

        if (!$decoded instanceof stdClass) {
            return null;
        }

        $key = $decoded->key ?? null;
        $version = $decoded->version ?? null;

        if (!is_string($key) || $key !== $registration->key) {
            return null;
        }

        if (!is_string($version) || trim($version) === '') {
            return null;
        }

        return ['key' => $key, 'version' => $version];
    }

    private static function decode(string $manifestFile): mixed
    {
        $json = is_file($manifestFile) ? file_get_contents($manifestFile) : false;

        if (!is_string($json)) {
            return null;
        }

        try {
            return json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }

    /**
     * @return list<ServiceDefinition>
     */
    private static function readServices(string $manifestFile): array
    {
        $file = dirname($manifestFile) . '/joos-services.php';
        $returned = is_file($file) ? self::includeServices($file) : null;

        if (!is_array($returned)) {
            return [];
        }

        $services = [];

        foreach ($returned as $service) {
            if (!$service instanceof ServiceDefinition) {
                return [];
            }

            $services[] = $service;
        }

        return $services;
    }

    /**
     * include, not require_once: the file returns the list, and a second read
     * in the same request, the warm command after boot, has to see it again.
     */
    private static function includeServices(string $file): mixed
    {
        try {
            return include $file;
        } catch (Throwable) {
            return null;
        }
    }
}
