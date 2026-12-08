<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel;

use JOOservices\Core\Container\ContainerLoader;
use JOOservices\Core\Module\ActiveModuleSet;
use LogicException;
use Psr\Container\ContainerInterface;

final class Kernel
{
    private static bool $booted = false;

    private static ?ContainerInterface $container = null;

    private static bool $containerCompiled = false;

    /**
     * The entry WordPress calls. It takes no argument on purpose: WordPress passes the
     * hook's own argument to every callback, an empty string for plugins_loaded, so a
     * parameter here would be filled with it and the kernel would look for the compiled
     * container in the wrong place on every real request.
     */
    public static function boot(): void
    {
        self::bootFrom(dirname(__DIR__, 2));
    }

    /**
     * @param string $root where to look for the compiled container. This is the seam a
     *                     test uses to decide whether a compiled container is present,
     *                     rather than depending on whether anyone has run the build.
     */
    public static function bootFrom(string $root): void
    {
        if (self::$booted) {
            return;
        }

        // The catalog remembered the active modules before this call. Nothing
        // remembered, and a site with no module, both keep the manifest hash.
        $loaded = (new ContainerLoader($root))->load(
            ActiveModuleSet::identities(),
            ActiveModuleSet::services(),
        );
        self::$container = $loaded->container;
        self::$containerCompiled = $loaded->compiled;
        $registrar = (new KernelBootRegistrarResolver())->resolve(self::$container);
        $registrar->register(self::$containerCompiled, self::$container);
        self::$booted = true;
    }

    public static function container(): ContainerInterface
    {
        if (self::$container === null) {
            throw new LogicException('The Core kernel has not booted.');
        }

        return self::$container;
    }

    public static function containerIsCompiled(): bool
    {
        return self::$containerCompiled;
    }

    public static function booted(): bool
    {
        return self::$booted;
    }
}
