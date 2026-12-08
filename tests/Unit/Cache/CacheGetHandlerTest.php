<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Cache\CacheGetHandler;
use JOOservices\Core\Cache\ExposedCacheGroups;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Cache\CachePort;
use PHPUnit\Framework\TestCase;

/**
 * cache.get@v1 answers the stored value of an allowlisted group and reports an
 * absent entry as null rather than as an error.
 */
final class CacheGetHandlerTest extends TestCase
{
    public function testItAnswersTheStoredValueOfAnExposedGroup(): void
    {
        $cache = $this->cache(['joos_module_state|abc' => ['id' => '1']]);
        $handler = $this->handler(['joos_module_state'], $cache);

        self::assertSame(
            ['group' => 'joos_module_state', 'key' => 'abc', 'value' => ['id' => '1']],
            $handler->handle(['group' => 'joos_module_state', 'key' => 'abc']),
        );
    }

    public function testAnAbsentEntryAnswersNullRatherThanAnError(): void
    {
        $handler = $this->handler(['joos_module_state'], $this->cache([]));

        self::assertSame(
            ['group' => 'joos_module_state', 'key' => 'absent', 'value' => null],
            $handler->handle(['group' => 'joos_module_state', 'key' => 'absent']),
        );
    }

    public function testAGroupOutsideTheAllowlistIsRefusedAsNotExposed(): void
    {
        $handler = $this->handler(['joos_module_state'], $this->cache(['other|abc' => 'secret']));

        $this->expectException(ProblemException::class);

        try {
            $handler->handle(['group' => 'other', 'key' => 'abc']);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.cache.not_exposed', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testTheRefusalDoesNotSayWhetherTheGroupExists(): void
    {
        $handler = $this->handler(['joos_module_state'], $this->cache(['other|abc' => 'secret']));
        $refusals = [];

        foreach (['other', 'no_such_group_at_all'] as $group) {
            try {
                $handler->handle(['group' => $group, 'key' => 'abc']);
            } catch (ProblemException $refusal) {
                $refusals[] = [$refusal->problemCode(), $refusal->getMessage()];
            }
        }

        // A refusal that differed between a held group and an unknown one would let a
        // caller map which groups a site holds, one guess at a time.
        self::assertCount(2, $refusals);
        self::assertSame($refusals[0] ?? null, $refusals[1] ?? null);
    }

    public function testACredentialShapedValueIsRedactedOnTheWayOut(): void
    {
        $handler = $this->handler(
            ['joos_module_state'],
            $this->cache(['joos_module_state|abc' => 'Bearer abc.def']),
        );

        $answer = $handler->handle(['group' => 'joos_module_state', 'key' => 'abc']);

        self::assertIsArray($answer);
        self::assertSame(Redactor::PLACEHOLDER, $answer['value']);
        self::assertStringNotContainsString('Bearer abc.def', (string) json_encode($answer));
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = $this->handler(['joos_module_state'], $this->cache([]));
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

    /**
     * @param list<string> $exposed
     */
    private function handler(array $exposed, CachePort $cache): CacheGetHandler
    {
        return new CacheGetHandler(new ExposedCacheGroups($exposed), $cache, new Redactor());
    }

    /**
     * @param array<string, mixed> $entries
     */
    private function cache(array $entries): CachePort
    {
        return new class ($entries) implements CachePort {
            /** @param array<string, mixed> $entries */
            public function __construct(private readonly array $entries)
            {
            }

            public function get(string $group, string $key): mixed
            {
                return $this->entries[$group . '|' . $key] ?? null;
            }

            public function set(string $group, string $key, mixed $value, int $ttl = 0): void
            {
            }

            public function delete(string $group, string $key): void
            {
            }

            public function invalidate(string $group): void
            {
            }
        };
    }
}
