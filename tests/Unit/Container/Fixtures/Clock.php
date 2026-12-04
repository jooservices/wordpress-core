<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container\Fixtures;

final class Clock
{
    public function now(): string
    {
        return 'fixture-clock';
    }
}
