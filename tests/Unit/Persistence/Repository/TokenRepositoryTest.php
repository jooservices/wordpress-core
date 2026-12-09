<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Repository\TokenRepository;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use PHPUnit\Framework\TestCase;

final class TokenRepositoryTest extends TestCase
{
    private ScriptedDatabase $database;

    private ArrayCache $cache;

    private TokenRepository $tokens;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->cache = new ArrayCache();
        $this->tokens = new TokenRepository($this->database, $this->cache);
    }

    public function testFindByIdReadsTheDatabaseEveryTimeItIsAsked(): void
    {
        // It answers an operator naming a token, not the authentication of every request,
        // and a stale answer there would revoke the wrong row.
        $this->database->queuedRows = [['id' => '3', 'token_hash' => 'the hash']];

        self::assertSame(['id' => '3', 'token_hash' => 'the hash'], $this->tokens->findById(3));
        $this->tokens->findById(3);

        // Two reads, two statements, and the cache was never asked or written.
        self::assertCount(2, $this->database->statements);
        self::assertSame([], $this->cache->log);
    }

    public function testFindByIdAnswersNothingForATokenTheSiteDoesNotHave(): void
    {
        self::assertNull($this->tokens->findById(404));
    }

    public function testCreateStoresTheHashAndDropsAnyCachedEntry(): void
    {
        self::assertTrue($this->tokens->create('h1', 'CI', 4, '["read"]', '2027-01-01 00:00:00'));
        self::assertSame(
            ['wp_joos_tokens', 'h1', 'CI', 4, '["read"]', '2027-01-01 00:00:00'],
            $this->database->statements[0][1],
        );
        self::assertSame(['delete joos_tokens|h1'], $this->cache->log);
    }

    public function testCreateReportsAHashThatIsAlreadyStored(): void
    {
        $this->database->affected = 0;

        self::assertFalse($this->tokens->create('h1', 'CI', 4, '[]'));
    }

    public function testFindByHashReadsTheDatabaseOnceThenTheCache(): void
    {
        /** @var array<string, string|null> $row */
        $row = ['token_hash' => 'h1', 'revoked_at' => null];
        $this->database->queuedRows = [$row];

        self::assertSame([$row, $row], [$this->tokens->findByHash('h1'), $this->tokens->findByHash('h1')]);
        self::assertCount(1, $this->database->statements);
        self::assertSame(['wp_joos_tokens', 'h1'], $this->database->statements[0][1]);
    }

    public function testAMissingTokenIsNotCached(): void
    {
        self::assertNull($this->tokens->findByHash('nope'));
        self::assertNull($this->tokens->findByHash('nope'));

        self::assertCount(2, $this->database->statements);
        self::assertSame([], $this->cache->entries);
    }

    public function testRevokeDropsTheCachedEntryAndReportsWhetherItRevoked(): void
    {
        $this->database->queuedRows = [['token_hash' => 'h1', 'revoked_at' => null]];
        $this->tokens->findByHash('h1');

        self::assertTrue($this->tokens->revoke('h1'));
        self::assertNull($this->cache->get('joos_tokens', 'h1'));

        $this->database->affected = 0;

        self::assertFalse($this->tokens->revoke('h1'));
    }

    public function testMarkUsedDropsTheCachedEntry(): void
    {
        $this->cache->set('joos_tokens', 'h1', ['token_hash' => 'h1']);

        $this->tokens->markUsed('h1');

        self::assertNull($this->cache->get('joos_tokens', 'h1'));
        self::assertSame(['wp_joos_tokens', 'h1'], $this->database->statements[0][1]);
    }
}
