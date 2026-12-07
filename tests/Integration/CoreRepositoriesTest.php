<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * The repositories on a real WordPress and a real MySQL: every statement runs
 * prepared against the real tables, and the object cache is the real one, so what
 * is asserted is what a request would see, including a cache entry dropped by a write.
 */
final class CoreRepositoriesTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $seen = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$seen = Site::evaluate(<<<'PHP'
            use JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort;
            use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
            use JOOservices\Core\Persistence\Repository\AuditRepository;
            use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
            use JOOservices\Core\Persistence\Repository\JobRepository;
            use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
            use JOOservices\Core\Persistence\Repository\TokenRepository;

            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();

            global $wpdb;
            $database = new WpdbDatabase($wpdb);
            $cache = new WordPressCachePort();
            $seen = [];

            $audit = new AuditRepository($database);
            $audit->append('user:1', 'orders.create', 'allowed', 'req-1', 12, '{"a":1}');
            $audit->append('user:1', 'orders.create', 'denied', 'req-2', 3);
            $seen['auditByCapability'] = array_column($audit->recentByCapability('orders.create', 5), 'result');
            $seen['auditByRequest'] = array_column($audit->byRequestId('req-1'), 'context');
            $seen['auditNoContext'] = array_column($audit->byRequestId('req-2'), 'context');

            $tokens = new TokenRepository($database, $cache);
            $seen['tokenCreated'] = $tokens->create(str_repeat('a', 64), 'CI', 1, '["read"]');
            $seen['tokenDuplicate'] = $tokens->create(str_repeat('a', 64), 'CI', 1, '["read"]');
            $row = $tokens->findByHash(str_repeat('a', 64));
            $seen['tokenExpiry'] = $row === null ? 'missing' : ($row['expires_at'] ?? 'null');
            $tokens->findByHash(str_repeat('a', 64));
            $seen['tokenCached'] = wp_cache_get(str_repeat('a', 64), 'joos_tokens') !== false;
            $seen['tokenRevoked'] = $tokens->revoke(str_repeat('a', 64));
            $seen['tokenDroppedOnWrite'] = wp_cache_get(str_repeat('a', 64), 'joos_tokens') === false;
            $seen['tokenAfterRevoke'] = $tokens->findByHash(str_repeat('a', 64))['revoked_at'] !== null;
            $seen['tokenRevokedTwice'] = $tokens->revoke(str_repeat('a', 64));
            $seen['tokenUnknown'] = $tokens->findByHash(str_repeat('b', 64));
            $tokens->markUsed(str_repeat('a', 64));
            $seen['tokenUsed'] = $tokens->findByHash(str_repeat('a', 64))['last_used_at'] !== null;

            $idempotency = new IdempotencyRepository($database, $cache);
            $seen['claimFirst'] = $idempotency->claim('rest', 'k1', str_repeat('c', 64), 3600);
            $seen['claimSecond'] = $idempotency->claim('rest', 'k1', str_repeat('c', 64), 3600);
            $seen['idempotencyOpen'] = $idempotency->find('rest', 'k1')['response'];
            $idempotency->complete('rest', 'k1', '{"ok":true}', 201);
            $found = $idempotency->find('rest', 'k1');
            $seen['idempotencyDone'] = [$found['response'] ?? null, $found['status_code'] ?? null];
            $idempotency->claim('rest', 'gone', str_repeat('d', 64), 0);
            $seen['idempotencyExpired'] = $idempotency->find('rest', 'gone');
            $seen['purged'] = $idempotency->purge();

            $states = new ModuleStateRepository($database, $cache);
            $states->save('orders', 'installed', '1.0.0');
            $states->find('orders');
            $states->save('orders', 'active', '1.1.0');
            $seen['moduleAfterSave'] = $states->find('orders');
            $states->save('billing', 'active', '2.0.0');
            $seen['moduleAll'] = array_column($states->all(), 'module');
            $states->remove('billing');
            $seen['moduleRemoved'] = $states->find('billing');

            $jobs = new JobRepository($database);
            $seen['jobQueued'] = $jobs->enqueue('mail.send', '{"to":"a"}', 60, 'job-key');
            $seen['jobPlain'] = $jobs->enqueue('mail.send', '{}');
            $seen['jobByKey'] = $jobs->findByIdempotencyKey('job-key')['kind'] ?? null;
            $seen['jobPending'] = count($jobs->byStatus('pending'));
            $seen['jobNullKeys'] = count(array_filter(
                $jobs->byStatus('pending'),
                static fn (array $job): bool => $job['idempotency_key'] === null,
            ));

            $required = \JOOservices\Core\Capability\Contract\TransactionMode::REQUIRED;
            $unit = new \JOOservices\Core\Persistence\Transaction\UnitOfWork($database);
            $inner = fn (): bool => $unit->run($required, fn (): bool => true);
            $seen['savepointsStillWork'] = $unit->run($required, $inner);

            joos_result($seen);
            PHP);
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAuditRowsAreReadBackNewestFirstAndByRequest(): void
    {
        self::assertSame(['denied', 'allowed'], self::$seen['auditByCapability']);
        self::assertSame(['{"a":1}'], self::$seen['auditByRequest']);
        self::assertSame([null], self::$seen['auditNoContext']);
    }

    public function testATokenIsCachedAndTheCacheIsDroppedByEveryWriteThatChangesIt(): void
    {
        self::assertTrue(self::$seen['tokenCreated']);
        self::assertFalse(self::$seen['tokenDuplicate']);
        self::assertSame('null', self::$seen['tokenExpiry']);
        self::assertTrue(self::$seen['tokenCached']);
        self::assertTrue(self::$seen['tokenRevoked']);
        self::assertTrue(self::$seen['tokenDroppedOnWrite']);
        self::assertTrue(self::$seen['tokenAfterRevoke']);
        self::assertFalse(self::$seen['tokenRevokedTwice']);
        self::assertNull(self::$seen['tokenUnknown']);
        self::assertTrue(self::$seen['tokenUsed']);
    }

    public function testAnIdempotencyKeyIsClaimedOnceAnsweredAndPurgedWhenExpired(): void
    {
        self::assertTrue(self::$seen['claimFirst']);
        self::assertFalse(self::$seen['claimSecond']);
        self::assertNull(self::$seen['idempotencyOpen']);
        self::assertSame(['{"ok":true}', '201'], self::$seen['idempotencyDone']);
        self::assertNull(self::$seen['idempotencyExpired']);
        self::assertSame(1, self::$seen['purged']);
    }

    public function testModuleStateIsReplacedListedAndRemoved(): void
    {
        $state = self::$seen['moduleAfterSave'];
        self::assertIsArray($state);
        self::assertSame(['active', '1.1.0'], [$state['state'], $state['version']]);
        self::assertSame(['billing', 'orders'], self::$seen['moduleAll']);
        self::assertNull(self::$seen['moduleRemoved']);
    }

    public function testJobsAreQueuedAndReadBack(): void
    {
        self::assertTrue(self::$seen['jobQueued']);
        self::assertTrue(self::$seen['jobPlain']);
        self::assertSame('mail.send', self::$seen['jobByKey']);
        self::assertSame(2, self::$seen['jobPending']);
        self::assertSame(1, self::$seen['jobNullKeys']);
    }

    public function testSavepointsStillWorkWithAQuotedName(): void
    {
        self::assertTrue(self::$seen['savepointsStillWork']);
    }
}
