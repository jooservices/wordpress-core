<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Retention;

use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Retention\RetentionPolicy;
use PHPUnit\Framework\TestCase;

final class RetentionPolicyTest extends TestCase
{
    public function testTheDocumentedDefaultsApplyWhenTheSiteSaysNothing(): void
    {
        $policy = new RetentionPolicy();

        self::assertSame(30, $policy->jobsDays);
        self::assertSame(7, $policy->idempotencyDays);
        self::assertSame(180, $policy->auditDays);
        self::assertSame(500, $policy->batchSize);
        self::assertSame(20, $policy->maxBatches);
    }

    public function testASiteOverridesOneWindowAndKeepsTheOthers(): void
    {
        $policy = new RetentionPolicy([CoreTables::AUDIT => 365, CoreTables::JOBS => '14'], 100, 3);

        self::assertSame([14, 7, 365], [$policy->jobsDays, $policy->idempotencyDays, $policy->auditDays]);
        self::assertSame([100, 3], [$policy->batchSize, $policy->maxBatches]);
    }

    public function testAWindowThatCouldDeleteEverythingIsIgnored(): void
    {
        $policy = new RetentionPolicy([
            CoreTables::JOBS => 0,
            CoreTables::IDEMPOTENCY => -3,
            CoreTables::AUDIT => 'soon',
        ]);

        self::assertSame([30, 7, 180], [$policy->jobsDays, $policy->idempotencyDays, $policy->auditDays]);
    }

    public function testABatchIsNeverSmallerThanOneRow(): void
    {
        $policy = new RetentionPolicy([], 0, -1);

        self::assertSame([1, 1], [$policy->batchSize, $policy->maxBatches]);
    }
}
