<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Retention on a real WordPress and a real MySQL. Rows are seeded far older than every
 * window, the scheduled job and the command are run, and what is asserted is what is
 * left in the tables: the expired rows gone, the counts audited, and every row a job
 * in flight depends on still there.
 */
final class RetentionTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $seen = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        Site::activatePlugin();
        self::$seen = Site::evaluate(<<<'PHP'
            use JOOservices\Core\Adapter\WordPress\Cli\WpCliRegistrar;
            use JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort;
            use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
            use JOOservices\Core\Adapter\WordPress\Retention\RetentionSchedule;
            use JOOservices\Core\Persistence\Repository\AuditRepository;
            use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
            use JOOservices\Core\Persistence\Repository\JobRepository;
            use JOOservices\Core\Retention\RetentionPolicy;
            use JOOservices\Core\Retention\RetentionService;

            global $wpdb;
            $prefix = $wpdb->get_blog_prefix();
            $jobs = $prefix . 'joos_jobs';
            $idempotency = $prefix . 'joos_idempotency';
            $audit = $prefix . 'joos_audit';
            foreach ([$jobs, $idempotency, $audit] as $table) {
                $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $table));
            }

            function joos_job(string $status, string $key, int $ageDays, ?string $lease): void
            {
                global $wpdb;
                $wpdb->query($wpdb->prepare(
                    'INSERT INTO %i (kind, payload, status, attempts, run_after, lease_until, idempotency_key,'
                    . ' created_at, updated_at) VALUES (%s, %s, %s, 0, UTC_TIMESTAMP(), '
                    . ($lease === null ? 'NULL' : 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . $lease . ' DAY)')
                    . ', %s, DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY),'
                    . ' DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY))',
                    $wpdb->get_blog_prefix() . 'joos_jobs', 'mail.send', '{}', $status, $key, $ageDays, $ageDays,
                ));
            }

            function joos_key(string $key, int $expiredDaysAgo): void
            {
                global $wpdb;
                $wpdb->query($wpdb->prepare(
                    'INSERT INTO %i (scope, idempotency_key, request_hash, created_at, expires_at)'
                    . ' VALUES (%s, %s, %s, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 500 DAY),'
                    . ' DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY))',
                    $wpdb->get_blog_prefix() . 'joos_idempotency', 'rest', $key, str_repeat('a', 64), $expiredDaysAgo,
                ));
            }

            function joos_audit_row(int $ageDays): void
            {
                global $wpdb;
                $wpdb->query($wpdb->prepare(
                    'INSERT INTO %i (actor, capability, result, request_id, duration_ms, created_at)'
                    . ' VALUES (%s, %s, %s, %s, 1, DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY))',
                    $wpdb->get_blog_prefix() . 'joos_audit', 'user:1', 'orders.create', 'ok',
                    'req-' . $ageDays, $ageDays,
                ));
            }

            // Jobs, every one far past the 30 day window except where the name says so.
            joos_job('completed', 'k-completed', 400, null);
            joos_job('failed', 'k-failed', 400, null);
            joos_job('completed', 'k-recent', 1, null);
            joos_job('pending', 'k-pending', 400, null);
            joos_job('claimed', 'k-claimed', 400, '1');
            joos_job('running', 'k-running', 400, null);
            joos_job('completed', 'k-leased', 400, '1');

            // Idempotency records, every one expired far longer ago than the 7 day window
            // except where the name says so.
            $keys = ['k-completed', 'k-failed', 'k-pending', 'k-claimed', 'k-running', 'k-leased', 'k-orphan'];
            foreach ($keys as $key) {
                joos_key($key, 400);
            }
            joos_key('k-just-expired', 1);

            // Audit rows: three past the 180 day window, one inside it.
            foreach ([400, 401, 402, 1] as $age) {
                joos_audit_row($age);
            }

            $seen = [];
            $seen['scheduled'] = is_int(wp_next_scheduled(RetentionSchedule::HOOK));
            $seen['recurrence'] = wp_get_schedule(RetentionSchedule::HOOK);

            // The scheduled job is the hook, so firing the hook is what cron does.
            do_action(RetentionSchedule::HOOK);

            $remaining = static fn (string $table, string $column): array => $wpdb->get_col(
                $wpdb->prepare('SELECT %i FROM %i ORDER BY %i', $column, $table, $column),
            );
            $seen['jobsLeft'] = $remaining($jobs, 'idempotency_key');
            $seen['keysLeft'] = $remaining($idempotency, 'idempotency_key');
            $seen['auditLeft'] = $wpdb->get_col($wpdb->prepare(
                'SELECT request_id FROM %i WHERE actor <> %s ORDER BY request_id',
                $audit,
                'system:retention',
            ));
            $runs = $wpdb->get_results($wpdb->prepare(
                'SELECT actor, capability, result, request_id, context FROM %i WHERE actor = %s',
                $audit,
                'system:retention',
            ), ARRAY_A);
            $seen['runAudit'] = $runs;

            // The command on a site with nothing left to remove: it prints a count per table.
            $printed = [];
            if (!class_exists('WP_CLI', false)) {
                eval('class WP_CLI { public static array $out = [];'
                    . ' public static function success(string $m): void { self::$out[] = $m; }'
                    . ' public static function warning(string $m): void { self::$out[] = $m; } }');
            }
            $seen['commandCounts'] = WpCliRegistrar::retention();
            $seen['commandPrinted'] = \WP_CLI::$out;

            // A run is bounded: with batches of one and two batches allowed, five old rows leave
            // two behind, which the next run takes.
            foreach ([401, 402, 403, 404, 405] as $age) {
                joos_audit_row($age);
            }
            $database = new WpdbDatabase($wpdb);
            $bounded = new RetentionService(
                new AuditRepository($database),
                new JobRepository($database),
                new IdempotencyRepository($database, new WordPressCachePort()),
                new RetentionPolicy([], 1, 2),
            );
            $seen['boundedCounts'] = $bounded->run();
            $seen['boundedLeft'] = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE request_id LIKE %s',
                $audit,
                'req-4%',
            ));

            joos_result($seen);
            PHP);
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheKernelSchedulesTheRunDaily(): void
    {
        self::assertTrue(self::$seen['scheduled']);
        self::assertSame('daily', self::$seen['recurrence']);
    }

    public function testExpiredJobsAreRemovedAndEveryJobInFlightSurvivesWhateverItsAge(): void
    {
        // Completed and failed are gone. Pending, claimed, an unknown status and a finished
        // job still holding a lease all survive 400 days of age, and so does a recent job.
        self::assertSame(
            ['k-claimed', 'k-leased', 'k-pending', 'k-recent', 'k-running'],
            self::$seen['jobsLeft'],
        );
    }

    public function testAnIdempotencyRecordAJobInFlightStillReferencesSurvivesItsExpiry(): void
    {
        // Only the records no job in flight refers to are removed: the key of a completed
        // job, of a failed one, and one no job ever carried. The key that expired a day ago
        // is still inside its window.
        self::assertSame(
            ['k-claimed', 'k-just-expired', 'k-leased', 'k-pending', 'k-running'],
            self::$seen['keysLeft'],
        );
    }

    public function testExpiredAuditRowsAreRemovedAndRecentOnesStay(): void
    {
        self::assertSame(['req-1'], self::$seen['auditLeft']);
    }

    public function testTheRunIsAuditedWithTheCountsItRemoved(): void
    {
        $runs = self::$seen['runAudit'];
        self::assertIsArray($runs);
        self::assertCount(1, $runs);
        $run = $runs[0];
        self::assertIsArray($run);
        self::assertSame(
            ['system:retention', 'core.retention.run', 'ok'],
            [$run['actor'], $run['capability'], $run['result']],
        );
        self::assertSame(
            '{"removed":{"joos_jobs":2,"joos_idempotency":3,"joos_audit":3}}',
            $run['context'],
        );
    }

    public function testTheCommandRunsOnceAndPrintsTheCountsOfEveryTable(): void
    {
        self::assertSame(
            ['joos_jobs' => 0, 'joos_idempotency' => 0, 'joos_audit' => 0],
            self::$seen['commandCounts'],
        );
        self::assertSame(
            ['joos_jobs: removed 0.', 'joos_idempotency: removed 0.', 'joos_audit: removed 0.'],
            self::$seen['commandPrinted'],
        );
    }

    public function testARunIsBoundedAndLeavesTheRestForTheNextOne(): void
    {
        self::assertSame(
            ['joos_jobs' => 0, 'joos_idempotency' => 0, 'joos_audit' => 2],
            self::$seen['boundedCounts'],
        );
        self::assertSame(3, self::$seen['boundedLeft']);
    }
}
