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
    }

    protected function setUp(): void
    {
        CacheProbe::$store = [];
        CacheProbe::$expiry = [];
        $this->cache = new WordPressCachePort();
    }

    public function testAnEntryComesBackFromItsGroupAndKey(): void
    {
        $this->cache->set('joos_tokens', 'abc', ['id' => '1', 'revoked_at' => null], 60);

        self::assertSame(['id' => '1', 'revoked_at' => null], $this->cache->get('joos_tokens', 'abc'));
        self::assertSame(60, CacheProbe::$expiry['joos_tokens|abc']);
        self::assertNull($this->cache->get('other_group', 'abc'));
    }

    public function testAMissIsNull(): void
    {
        self::assertNull($this->cache->get('joos_tokens', 'absent'));
    }

    public function testAnEntryThatIsNotARowIsAMiss(): void
    {
        CacheProbe::$store['joos_tokens|abc'] = 'not a row';

        self::assertNull($this->cache->get('joos_tokens', 'abc'));
    }

    public function testAForeignValueInsideARowBecomesAStringOrNull(): void
    {
        CacheProbe::$store['joos_tokens|abc'] = ['id' => 7, 'odd' => ['x']];

        self::assertSame(['id' => '7', 'odd' => null], $this->cache->get('joos_tokens', 'abc'));
    }

    public function testDeleteRemovesOnlyThatEntry(): void
    {
        $this->cache->set('g', 'a', ['x' => '1']);
        $this->cache->set('g', 'b', ['x' => '2']);

        $this->cache->delete('g', 'a');

        self::assertNull($this->cache->get('g', 'a'));
        self::assertSame(['x' => '2'], $this->cache->get('g', 'b'));
    }
}
