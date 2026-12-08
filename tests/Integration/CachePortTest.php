<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * The cache port on a disposable site that has no external object cache: the
 * real WordPress object cache is per request, and the test records which backend
 * each measurement used, so a run that adds a drop-in still reports it.
 */
final class CachePortTest extends TestCase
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

            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';

            $cache = new WordPressCachePort();
            $seen = [];

            $seen['backend'] = wp_using_ext_object_cache() ? 'external' : 'builtin';

            $cache->set('joos_cache_test', 'a', ['v' => 1]);
            $seen['roundTrip'] = $cache->get('joos_cache_test', 'a');
            $seen['miss'] = $cache->get('joos_cache_test', 'absent');

            $cache->set('joos_cache_test', 'b', 'value-b');
            $cache->invalidate('joos_cache_test');
            $seen['invalidatedA'] = $cache->get('joos_cache_test', 'a');
            $seen['invalidatedB'] = $cache->get('joos_cache_test', 'b');

            $cache->set('joos_cache_test', 'c', 'value-c');
            $cache->delete('joos_cache_test', 'c');
            $seen['deletedC'] = $cache->get('joos_cache_test', 'c');

            joos_result($seen);
            PHP);
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheDisposableSiteHasNoExternalObjectCache(): void
    {
        self::assertSame('builtin', self::$seen['backend']);
    }

    public function testAValueRoundTripsAndAMissIsNull(): void
    {
        self::assertSame(['v' => 1], self::$seen['roundTrip']);
        self::assertNull(self::$seen['miss']);
    }

    public function testInvalidateOrphansTheWholeGroupAndDeleteDropsOneEntry(): void
    {
        self::assertNull(self::$seen['invalidatedA']);
        self::assertNull(self::$seen['invalidatedB']);
        self::assertNull(self::$seen['deletedC']);
    }
}
