<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel;

final class Kernel
{
    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;
    }

    public static function booted(): bool
    {
        return self::$booted;
    }
}
