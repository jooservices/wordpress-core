<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Repository\TokenRepository;
use PHPUnit\Framework\TestCase;

/**
 * The owner of joos_tokens.
 *
 * Nothing it reads is cached, which is the point of most of these tests: a revocation has
 * to hold for every request that starts after it returns, and a cached row filled by a
 * read that began earlier would outlive it.
 */
final class TokenRepositoryTest extends TestCase
{
    private ScriptedDatabase $database;

    private TokenRepository $tokens;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->tokens = new TokenRepository($this->database);
    }

    public function testFindByIdReadsTheDatabaseEveryTimeItIsAsked(): void
    {
        $this->database->queuedRows = [['id' => '3', 'token_hash' => 'the hash']];

        self::assertSame(['id' => '3', 'token_hash' => 'the hash'], $this->tokens->findById(3));
        $this->tokens->findById(3);

        self::assertCount(2, $this->database->statements);
    }

    public function testFindByIdAnswersNothingForATokenTheSiteDoesNotHave(): void
    {
        self::assertNull($this->tokens->findById(404));
    }

    public function testCreateStoresTheHash(): void
    {
        self::assertTrue($this->tokens->create('h1', 'CI', 4, '["read"]', '2027-01-01 00:00:00'));
        self::assertSame(
            ['wp_joos_tokens', 'h1', 'CI', 4, '["read"]', '2027-01-01 00:00:00'],
            $this->database->statements[0][1],
        );
    }

    public function testCreateReportsAHashThatIsAlreadyStored(): void
    {
        $this->database->affected = 0;

        self::assertFalse($this->tokens->create('h1', 'CI', 4, '[]'));
    }

    public function testFindByHashReadsTheDatabaseOnEveryCall(): void
    {
        // A row kept between calls is a row that can outlive its own revocation: the
        // read that filled it may have started before the revocation and landed after.
        /** @var array<string, string|null> $row */
        $row = ['token_hash' => 'h1', 'revoked_at' => null];
        $this->database->queuedRows = [$row];

        self::assertSame([$row, $row], [$this->tokens->findByHash('h1'), $this->tokens->findByHash('h1')]);
        self::assertCount(2, $this->database->statements);
        self::assertSame(['wp_joos_tokens', 'h1'], $this->database->statements[0][1]);
    }

    public function testAMissingTokenIsAnsweredAsNothingEveryTime(): void
    {
        self::assertNull($this->tokens->findByHash('nope'));
        self::assertNull($this->tokens->findByHash('nope'));

        self::assertCount(2, $this->database->statements);
    }

    public function testARevokedTokenIsReadAsRevokedByTheVeryNextCall(): void
    {
        $this->database->queuedRows = [['token_hash' => 'h1', 'revoked_at' => null]];
        $this->tokens->findByHash('h1');

        self::assertTrue($this->tokens->revoke('h1'));

        // The next read goes to the database, so it answers the row the revocation
        // wrote and not one a read before it had kept.
        $this->database->queuedRows = [['token_hash' => 'h1', 'revoked_at' => '2026-12-09 00:00:00']];

        self::assertSame(
            ['token_hash' => 'h1', 'revoked_at' => '2026-12-09 00:00:00'],
            $this->tokens->findByHash('h1'),
        );
    }

    public function testRevokeReportsWhetherItRevoked(): void
    {
        self::assertTrue($this->tokens->revoke('h1'));

        $this->database->affected = 0;

        self::assertFalse($this->tokens->revoke('h1'));
    }

    public function testMarkUsedStampsTheRowOfThatHash(): void
    {
        $this->tokens->markUsed('h1');

        self::assertStringContainsString('SET last_used_at', $this->database->statements[0][0]);
        self::assertSame(['wp_joos_tokens', 'h1'], $this->database->statements[0][1]);
    }
}
