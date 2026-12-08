<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Cache\ExposedCacheGroups;
use PHPUnit\Framework\TestCase;

/**
 * The allowlist of cache groups Core answers for.
 */
final class ExposedCacheGroupsTest extends TestCase
{
    public function testItAllowsOnlyAGroupThatIsListed(): void
    {
        $exposed = new ExposedCacheGroups(['joos_module_state', 'joos_idempotency']);

        self::assertTrue($exposed->allows('joos_module_state'));
        self::assertTrue($exposed->allows('joos_idempotency'));
        self::assertFalse($exposed->allows('some_plugin_internal'));
    }

    public function testItIgnoresARepeatedGroupAndReportsWhatItHolds(): void
    {
        $exposed = new ExposedCacheGroups(['joos_module_state', 'joos_module_state', 'joos_idempotency']);

        self::assertSame(['joos_module_state', 'joos_idempotency'], $exposed->groups());
    }
}
