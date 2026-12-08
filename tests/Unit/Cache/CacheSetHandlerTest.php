<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Cache\CacheSetHandler;
use JOOservices\Core\Cache\ExposedCacheGroups;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\TestCase;

/**
 * cache.set@v1 stores an entry in an allowlisted group and passes the declared ttl
 * through to the port.
 */
final class CacheSetHandlerTest extends TestCase
{
    public function testItStoresAnEntryAndReadsBackWhatItStoredRedacted(): void
    {
        $cache = new RecordingCachePort();
        $handler = new CacheSetHandler(new ExposedCacheGroups(['joos_module_state']), $cache, new Redactor());

        $answer = $handler->handle(['group' => 'joos_module_state', 'key' => 'abc', 'value' => ['id' => '1']]);

        self::assertSame(
            ['group' => 'joos_module_state', 'key' => 'abc', 'value' => ['id' => '1']],
            $answer,
        );
        self::assertSame([['joos_module_state', 'abc', ['id' => '1'], 0]], $cache->writes);
    }

    public function testTheDeclaredTtlReachesThePort(): void
    {
        $cache = new RecordingCachePort();
        $handler = new CacheSetHandler(new ExposedCacheGroups(['joos_module_state']), $cache, new Redactor());

        $handler->handle(['group' => 'joos_module_state', 'key' => 'abc', 'value' => 'x', 'ttl' => 5]);

        self::assertSame([['joos_module_state', 'abc', 'x', 5]], $cache->writes);
    }

    public function testAGroupOutsideTheAllowlistIsRefusedBeforeAnythingIsWritten(): void
    {
        $cache = new RecordingCachePort();
        $handler = new CacheSetHandler(new ExposedCacheGroups(['joos_module_state']), $cache, new Redactor());

        try {
            $handler->handle(['group' => 'some_plugin_internal', 'key' => 'abc', 'value' => 'secret']);
            self::fail('The handler wrote a group the allowlist does not cover.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.cache.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $cache->writes);
    }

    public function testACredentialIsStoredButNeverReadBack(): void
    {
        $cache = new RecordingCachePort();
        $handler = new CacheSetHandler(new ExposedCacheGroups(['joos_module_state']), $cache, new Redactor());

        $answer = $handler->handle(['group' => 'joos_module_state', 'key' => 'abc', 'value' => 'Bearer abc.def']);

        self::assertIsArray($answer);
        self::assertSame(Redactor::PLACEHOLDER, $answer['value']);
        self::assertStringNotContainsString('Bearer abc.def', (string) json_encode($answer));
        // What was asked for is what was stored: redaction is for the answer, not the cache.
        self::assertSame([['joos_module_state', 'abc', 'Bearer abc.def', 0]], $cache->writes);
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = new CacheSetHandler(
            new ExposedCacheGroups(['joos_module_state']),
            new RecordingCachePort(),
            new Redactor(),
        );
        $inputs = [
            ['group' => 'joos_module_state', 'key' => 'abc'],
            ['group' => 'joos_module_state', 'value' => 'x'],
            ['group' => 1, 'key' => 'abc', 'value' => 'x'],
            ['group' => 'joos_module_state', 'key' => 1, 'value' => 'x'],
            ['group' => 'joos_module_state', 'key' => 'abc', 'value' => 'x', 'ttl' => 'soon'],
            ['group' => 'joos_module_state', 'key' => 'abc', 'value' => 'x', 'ttl' => -1],
            'joos_module_state',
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
