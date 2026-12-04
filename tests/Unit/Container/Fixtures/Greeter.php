<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container\Fixtures;

final class Greeter
{
    public function __construct(
        public readonly Clock $clock,
        public readonly string $siteName,
    ) {
    }
}
