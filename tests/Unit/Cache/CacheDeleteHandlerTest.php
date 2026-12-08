<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Cache\CacheDeleteHandler;
use JOOservices\Core\Cache\ExposedCacheGroups;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\TestCase;

/**
 * cache.delete@v1 removes an entry from an allowlisted group and refuses every
 * other group.
 */
final class CacheDeleteHandlerTest extends TestCase
{
    public function testItRemovesAnEntryOfAnExposedGroup(): void
    {
        $cache = new RecordingCachePort();
        $cache->set('joos_module_state', 'abc', ['id' => '1']);
        $handler = new CacheDeleteHandler(new ExposedCacheGroups(['joos_module_state']), $cache);

        $answer = $handler->handle(['group' => 'joos_module_state', 'key' => 'abc']);

        self::assertSame(['group' => 'joos_module_state', 'key' => 'abc'], $answer);
        self::assertSame([['joos_module_state', 'abc']], $cache->deletes);
        self::assertNull($cache->get('joos_module_state', 'abc'));
    }

    public function testAGroupOutsideTheAllowlistIsRefusedBeforeAnythingIsRemoved(): void
    {
        $cache = new RecordingCachePort();
        $handler = new CacheDeleteHandler(new ExposedCacheGroups(['joos_module_state']), $cache);

        try {
            $handler->handle(['group' => 'some_plugin_internal', 'key' => 'abc']);
            self::fail('The handler removed from a group the allowlist does not cover.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.cache.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $cache->deletes);
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = new CacheDeleteHandler(new ExposedCacheGroups(['joos_module_state']), new RecordingCachePort());
        $inputs = [
            ['group' => 'joos_module_state'],
            ['key' => 'abc'],
            ['group' => 1, 'key' => 'abc'],
            ['group' => 'joos_module_state', 'key' => 1],
            'joos_module_state',
            null,
        ];

        foreach ($inputs as $input) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }
}
