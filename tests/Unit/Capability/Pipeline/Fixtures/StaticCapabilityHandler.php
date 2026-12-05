<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures;

use JOOservices\Core\Capability\Contract\CapabilityHandler;

final class StaticCapabilityHandler implements CapabilityHandler
{
    /** @param array<string, mixed> $result */
    public function __construct(private readonly array $result)
    {
    }

    public function handle(mixed $input): mixed
    {
        return $this->result;
    }
}
