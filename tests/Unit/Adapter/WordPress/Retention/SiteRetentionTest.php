<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Retention;

use JOOservices\Core\Adapter\WordPress\Retention\SiteRetention;
use JOOservices\Core\Adapter\WordPress\Retention\RetentionSchedule;
use PHPUnit\Framework\TestCase;

final class SiteRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        // Both stand-ins are guarded or harmless to share with the other tests of the process,
        // so nothing here needs a process of its own.
        require_once __DIR__ . '/../../../Fixtures/options.php';
        require_once __DIR__ . '/../../../Fixtures/wpdb.php';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['joos_options'], $GLOBALS['wpdb']);
    }

    public function testTheSiteOptionOverridesTheDefaults(): void
    {
        $GLOBALS['joos_options'] = [SiteRetention::OPTION => ['joos_audit' => 365]];

        $policy = SiteRetention::policy();

        self::assertSame([30, 7, 365], [$policy->jobsDays, $policy->idempotencyDays, $policy->auditDays]);
    }

    public function testAnOptionThatIsNotAnArrayChangesNothing(): void
    {
        $GLOBALS['joos_options'] = [SiteRetention::OPTION => 'forever'];

        self::assertSame(180, SiteRetention::policy()->auditDays);
    }

    public function testTheServiceRunsOnTheDatabaseWordPressHolds(): void
    {
        $GLOBALS['joos_options'] = [SiteRetention::OPTION => ['joos_jobs' => 3]];
        $wpdb = new \wpdb();
        $GLOBALS['wpdb'] = $wpdb;

        $removed = SiteRetention::service()->run();

        self::assertSame(['joos_jobs' => 0, 'joos_idempotency' => 0, 'joos_audit' => 0], $removed);
        self::assertStringContainsString('wp_joos_jobs', $wpdb->queries[0]);
        self::assertStringContainsString('|3|', $wpdb->queries[0]);
    }

    public function testTheScheduledEventRunsTheSameServiceOnce(): void
    {
        $GLOBALS['joos_options'] = [];
        $wpdb = new \wpdb();
        $GLOBALS['wpdb'] = $wpdb;

        RetentionSchedule::run();

        // Three deletions and the audit row of the run.
        self::assertCount(4, $wpdb->queries);
        self::assertStringStartsWith('DELETE FROM', $wpdb->queries[0]);
        self::assertStringStartsWith('INSERT INTO', $wpdb->queries[3]);
    }
}
