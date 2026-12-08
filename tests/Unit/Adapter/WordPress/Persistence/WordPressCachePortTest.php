<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Persistence;

use JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort;
use JOOservices\Core\Tests\Unit\Fixtures\CacheProbe;
use PHPUnit\Framework\TestCase;

final class WordPressCachePortTest extends TestCase
{
    private WordPressCachePort $cache;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/../../../Fixtures/wordpress-cache.php';
        // The generation counter lives in an option, which cannot be evicted while the
        // entries it governs survive.
        require_once __DIR__ . '/../../../Fixtures/options.php';
    }

    protected function setUp(): void
    {
        CacheProbe::$store = [];
        CacheProbe::$expiry = [];
        CacheProbe::$blogId = 1;
        $GLOBALS['joos_options'] = [];
        $this->cache = new WordPressCachePort();
    }

    public function testAnInvalidatedValueStaysGoneWhenTheCacheLosesEverythingButTheEntries(): void
    {
        // A persistent object cache evicts one entry while its neighbours survive. If
        // the generation counter lived in the cache it could fall back to zero while an
        // entry written under generation zero was still there, and this get would answer
        // a value the site had already invalidated. The counter is an option, which no
        // cache can evict.
        $this->cache->set('settings', 'blogname', 'before');
        $this->cache->invalidate('settings');
        $this->cache->set('settings', 'blogname', 'after');

        // Everything the cache holds is dropped except the entry written before the
        // invalidation, which is what an eviction of the newer key would leave behind.
        CacheProbe::$store = array_filter(
            CacheProbe::$store,
            static fn (mixed $value): bool => $value === 'before',
        );

        self::assertSame(['settings|1:0:blogname' => 'before'], CacheProbe::$store);
        self::assertNull($this->cache->get('settings', 'blogname'));
    }

    public function testAnEntryComesBackFromItsGroupAndKey(): void
    {
        $this->cache->set('joos_tokens', 'abc', ['id' => '1', 'revoked_at' => null], 60);

        self::assertSame(['id' => '1', 'revoked_at' => null], $this->cache->get('joos_tokens', 'abc'));
        self::assertNull($this->cache->get('other_group', 'abc'));
    }

    public function testTheTtlIsPassedToTheObjectCache(): void
    {
        $this->cache->set('joos_tokens', 'abc', ['id' => '1'], 60);

        self::assertSame(60, CacheProbe::$expiry['joos_tokens|1:0:abc']);
    }

    public function testAMissIsNull(): void
    {
        self::assertNull($this->cache->get('joos_tokens', 'absent'));
    }

    public function testAnyCacheableValueRoundTrips(): void
    {
        $this->cache->set('g', 'a', 42);
        $this->cache->set('g', 'b', 'text');
        $this->cache->set('g', 'c', true);
        $this->cache->set('g', 'd', ['nested' => ['list']]);

        self::assertSame(42, $this->cache->get('g', 'a'));
        self::assertSame('text', $this->cache->get('g', 'b'));
        self::assertTrue($this->cache->get('g', 'c'));
        self::assertSame(['nested' => ['list']], $this->cache->get('g', 'd'));
    }

    public function testDeleteRemovesOnlyThatEntry(): void
    {
        $this->cache->set('g', 'a', ['x' => '1']);
        $this->cache->set('g', 'b', ['x' => '2']);

        $this->cache->delete('g', 'a');

        self::assertNull($this->cache->get('g', 'a'));
        self::assertSame(['x' => '2'], $this->cache->get('g', 'b'));
    }

    public function testInvalidateOrphansEveryEntryOfTheGroupAlone(): void
    {
        $this->cache->set('g', 'a', ['x' => '1']);
        $this->cache->set('g', 'b', ['x' => '2']);
        $this->cache->set('other', 'c', ['x' => '3']);

        $this->cache->invalidate('g');

        self::assertNull($this->cache->get('g', 'a'));
        self::assertNull($this->cache->get('g', 'b'));
        self::assertSame(['x' => '3'], $this->cache->get('other', 'c'));
    }

    public function testAnEntryWrittenAfterInvalidationIsReadableAgain(): void
    {
        $this->cache->set('g', 'a', 'old');
        $this->cache->invalidate('g');
        $this->cache->set('g', 'a', 'new');

        self::assertSame('new', $this->cache->get('g', 'a'));
    }

    public function testAValueWrittenOnOneSiteIsNotReadableOnAnother(): void
    {
        CacheProbe::$blogId = 1;
        $GLOBALS['joos_options'] = [];
        $this->cache->set('g', 'a', 'site-one');

        CacheProbe::$blogId = 2;

        self::assertNull($this->cache->get('g', 'a'));

        CacheProbe::$blogId = 1;
        $GLOBALS['joos_options'] = [];

        self::assertSame('site-one', $this->cache->get('g', 'a'));
    }
}
