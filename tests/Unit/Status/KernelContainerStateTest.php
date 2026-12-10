<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Status;

use JOOservices\Core\Kernel\Kernel;
use JOOservices\Core\Status\KernelContainerState;
use PHPUnit\Framework\TestCase;

/**
 * The port exists so the reader can be told how the container was loaded.
 *
 * It holds one fact of the boot, which the kernel recorded, and the class exists only
 * to make that readable as a dependency rather than as a static call from a reader.
 */
final class KernelContainerStateTest extends TestCase
{
    public function testItAnswersWhatTheKernelRecordedForThisProcess(): void
    {
        $state = new KernelContainerState();
        // Read twice, because the port must not answer from something of its own: a
        // process that loaded the compiled container does not stop having loaded it.
        $first = $state->isCompiled();
        $second = $state->isCompiled();

        self::assertSame(Kernel::containerIsCompiled(), $first);
        self::assertSame($first, $second);
    }
}
