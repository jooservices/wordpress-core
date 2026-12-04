<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container\Fixtures;

final class Bundle
{
    /**
     * @param list<mixed> $items
     */
    public function __construct(
        public readonly array $items,
    ) {
    }
}
