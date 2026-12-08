<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Repository\JobRepository;
use PHPUnit\Framework\TestCase;

final class JobRepositoryTest extends TestCase
{
    private ScriptedDatabase $database;

    private JobRepository $jobs;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->jobs = new JobRepository($this->database);
    }

    public function testEnqueueSendsEveryValueAsAnArgumentAndNeverAClaimedNegativeDelay(): void
    {
        self::assertTrue($this->jobs->enqueue('mail.send', '{"to":"a"}', -5, 'key-1'));
        self::assertSame(
            ['wp_joos_jobs', 'mail.send', '{"to":"a"}', 0, 'key-1'],
            $this->database->statements[0][1],
        );

        $this->database->affected = 0;

        self::assertFalse($this->jobs->enqueue('mail.send', '{}'));
        self::assertSame(['wp_joos_jobs', 'mail.send', '{}', 0, ''], $this->database->statements[1][1]);
    }

    public function testFindByIdempotencyKeyReturnsTheRowOrNull(): void
    {
        self::assertNull($this->jobs->findByIdempotencyKey('key-1'));

        $this->database->queuedRows = [['id' => '3', 'idempotency_key' => 'key-1']];

        self::assertSame(['id' => '3', 'idempotency_key' => 'key-1'], $this->jobs->findByIdempotencyKey('key-1'));
        self::assertSame(['wp_joos_jobs', 'key-1'], $this->database->statements[1][1]);
    }

    public function testByStatusAsksForAtLeastOneRow(): void
    {
        $this->database->queuedRows = [['id' => '1']];

        self::assertSame([['id' => '1']], $this->jobs->byStatus('pending', 0));
        self::assertSame(['wp_joos_jobs', 'pending', 1], $this->database->statements[0][1]);

        $this->jobs->byStatus('failed');

        self::assertSame(['wp_joos_jobs', 'failed', 50], $this->database->statements[1][1]);
    }

    public function testOnlyFinishedUnleasedJobsPastTheWindowAreDeleted(): void
    {
        $this->database->affected = 2;

        self::assertSame(2, $this->jobs->deleteFinishedOlderThan(30, 500));

        [$sql, $arguments] = $this->database->statements[0];
        self::assertStringContainsString('status IN (%s, %s)', $sql);
        self::assertStringContainsString('updated_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)', $sql);
        self::assertStringContainsString('(lease_until IS NULL OR lease_until < UTC_TIMESTAMP())', $sql);
        self::assertSame(['wp_joos_jobs', 'completed', 'failed', 30, 500], $arguments);
    }
}
