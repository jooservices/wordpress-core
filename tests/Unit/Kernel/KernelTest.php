<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Kernel\Kernel;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    public function testAC2BootIsIdempotentAndReportsCorrectly(): void
    {
        self::assertFalse(Kernel::booted());

        Kernel::boot();

        self::assertTrue(Kernel::booted());

        Kernel::boot();

        self::assertTrue(Kernel::booted());
    }
}
