<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container\Fixtures;

final class Widget
{
    public function __construct(
        public readonly string $label,
    ) {
    }
}
