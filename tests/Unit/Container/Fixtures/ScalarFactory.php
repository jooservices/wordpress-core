<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container\Fixtures;

final class ScalarFactory
{
    public static function make(): string
    {
        return 'not-an-object';
    }
}
