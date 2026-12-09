<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use PHPUnit\Framework\TestCase;

final class IdempotencyRepositoryTest extends TestCase
{
    private ScriptedDatabase $database;

    private ArrayCache $cache;

    private IdempotencyRepository $idempotency;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->cache = new ArrayCache();
        $this->idempotency = new IdempotencyRepository($this->database, $this->cache);
    }

    public function testClaimReportsWhetherThisCallWonTheKey(): void
    {
        self::assertTrue($this->idempotency->claim('rest', 'k1', 'hash', 3600));
        self::assertSame(['wp_joos_idempotency', 'rest', 'k1', 'hash', 3600], $this->database->statements[1][1]);
        self::assertSame(['delete joos_idempotency|rest|k1'], $this->cache->log);

        $this->database->affected = 0;

        self::assertFalse($this->idempotency->claim('rest', 'k1', 'hash', 3600));
    }

    public function testClaimFreesTheKeyOfARecordWhoseWindowHasPassed(): void
    {
        // An expired record answers no retry, but its row still holds the unique key.
        // Removing that one row is what lets the same key be used again.
        $this->idempotency->claim('rest', 'k1', 'hash', 3600);

        [$sql, $arguments] = $this->database->statements[0];

        self::assertStringStartsWith('DELETE FROM %i', $sql);
        self::assertStringContainsString('expires_at <= UTC_TIMESTAMP()', $sql);
        self::assertSame(['wp_joos_idempotency', 'rest', 'k1'], $arguments);
    }

    public function testReleaseGivesTheKeyUpAndForgetsWhatWasCached(): void
    {
        // An attempt that could not answer must not leave a claim nothing completes:
        // every retry of that key would be refused until it expired.
        $this->idempotency->release('rest', 'k1');

        [$sql, $arguments] = $this->database->statements[0];

        self::assertStringStartsWith('DELETE FROM %i WHERE scope = %s AND idempotency_key = %s', $sql);
        self::assertSame(['wp_joos_idempotency', 'rest', 'k1'], $arguments);
        self::assertSame(['delete joos_idempotency|rest|k1'], $this->cache->log);
    }

    public function testFindReadsTheDatabaseOnceThenTheCacheForABoundedTime(): void
    {
        /** @var array<string, string|null> $row */
        $row = ['idempotency_key' => 'k1', 'response' => null];
        $this->database->queuedRows = [$row];

        $first = $this->idempotency->find('rest', 'k1');
        $second = $this->idempotency->find('rest', 'k1');

        self::assertSame([$row, $row], [$first, $second]);
        self::assertCount(1, $this->database->statements);
        self::assertSame(['wp_joos_idempotency', 'rest', 'k1'], $this->database->statements[0][1]);
        self::assertSame(IdempotencyRepository::CACHE_TTL, $this->cache->ttls['joos_idempotency|rest|k1']);
    }

    public function testAnUnknownKeyIsNotCached(): void
    {
        self::assertNull($this->idempotency->find('rest', 'k1'));
        self::assertSame([], $this->cache->entries);
    }

    public function testCompleteStoresTheAnswerAndDropsTheCachedRecord(): void
    {
        $this->cache->set('joos_idempotency', 'rest|k1', ['response' => null]);

        $this->idempotency->complete('rest', 'k1', '{"ok":true}', 201);

        self::assertNull($this->cache->get('joos_idempotency', 'rest|k1'));
        self::assertSame(
            ['wp_joos_idempotency', '{"ok":true}', 201, 'rest', 'k1'],
            $this->database->statements[0][1],
        );
    }

    public function testPurgeReturnsHowManyRowsWereRemoved(): void
    {
        $this->database->affected = 5;

        self::assertSame(5, $this->idempotency->purge());
        self::assertSame(['wp_joos_idempotency'], $this->database->statements[0][1]);
    }

    public function testExpiredRecordsAreDeletedOnlyWhenNoJobInFlightRefersToThem(): void
    {
        $this->database->affected = 3;

        self::assertSame(3, $this->idempotency->deleteExpiredUnreferenced(7, 500));

        [$sql, $arguments] = $this->database->statements[0];
        self::assertStringContainsString('expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)', $sql);
        self::assertStringContainsString(
            'AND NOT EXISTS (SELECT 1 FROM %i WHERE %i.idempotency_key = %i.idempotency_key',
            $sql,
        );
        self::assertStringContainsString('NOT (%i.status IN (%s, %s)', $sql);
        self::assertStringContainsString('LIMIT %d', $sql);
        self::assertSame(
            [
                'wp_joos_idempotency', 7, 'wp_joos_jobs', 'wp_joos_jobs', 'wp_joos_idempotency',
                'wp_joos_jobs', 'completed', 'failed', 'wp_joos_jobs', 'wp_joos_jobs', 500,
            ],
            $arguments,
        );
    }
}
