<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel;

use JOOservices\Core\Container\ContainerLoader;
use LogicException;
use Psr\Container\ContainerInterface;

final class Kernel
{
    private static bool $booted = false;

    private static ?ContainerInterface $container = null;

    private static bool $containerCompiled = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        $loaded = (new ContainerLoader(dirname(__DIR__, 2)))->load();
        self::$container = $loaded->container;
        self::$containerCompiled = $loaded->compiled;
        $registrar = (new KernelBootRegistrarResolver())->resolve(self::$container);
        $registrar->register(self::$containerCompiled);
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
