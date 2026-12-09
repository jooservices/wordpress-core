<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Idempotency;

use JOOservices\Core\Capability\Idempotency\IdempotencyWindow;

/**
 * A window of a fixed length, so a test can say exactly what the claim was given.
 */
final readonly class FixedWindow implements IdempotencyWindow
{
    public function __construct(private int $seconds)
    {
    }

    public function seconds(): int
    {
        return $this->seconds;
    }
}
