<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Transients\ExposedTransients;
use PHPUnit\Framework\TestCase;

/**
 * The allowlist answers only for the keys Core listed and forgets a repeated one.
 */
final class ExposedTransientsTest extends TestCase
{
    public function testItReportsWhatItHoldsAndRefusesEverythingElse(): void
    {
        $exposed = new ExposedTransients(['update_core', 'update_plugins']);

        self::assertSame(['update_core', 'update_plugins'], $exposed->keys());
        self::assertTrue($exposed->allows('update_core'));
        self::assertTrue($exposed->allows('update_plugins'));
        self::assertFalse($exposed->allows('update_themes'));
        self::assertFalse($exposed->allows('some_plugin_cache'));
    }

    public function testARepeatedKeyIsKeptOnce(): void
    {
        $exposed = new ExposedTransients(['update_core', 'update_core', 'update_plugins']);

        self::assertSame(['update_core', 'update_plugins'], $exposed->keys());
    }
}
