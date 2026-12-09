<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Identity;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Identity\TokenAuthenticator;
use JOOservices\Core\Identity\TokenScope;
use JOOservices\Core\Persistence\Repository\TokenRepository;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The token a request presented, turned into the actor it acts as.
 *
 * Every reason a token cannot be used answers the same refusal on purpose: telling a
 * caller that its guess was once a token, or that it has expired rather than never
 * existed, would answer a question it has no right to ask.
 */
final class TokenAuthenticatorTest extends TestCase
{
    private const PLAINTEXT = 'c0ffee';

    private ScriptedDatabase $database;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
    }

    public function testAHeaderWithoutTheSchemeCarriesNoToken(): void
    {
        foreach ([null, '', 'Basic abc', 'Bearer', 'Bearer    ', 7] as $header) {
            self::assertNull(TokenAuthenticator::presented($header), var_export($header, true));
        }
    }

    public function testTheSchemeIsReadHoweverItIsCased(): void
    {
        // HTTP says the scheme is case-insensitive, and a client that writes "bearer"
        // has presented a token.
        self::assertSame('abc', TokenAuthenticator::presented('bearer abc'));
        self::assertSame('abc', TokenAuthenticator::presented('Bearer abc '));
    }

    public function testAC2ATokenResolvesToTheAccountItWasIssuedForWithItsScope(): void
    {
        $this->database->queuedRows = [$this->row()];

        $actor = $this->authenticator()->actorFor(self::PLAINTEXT);

        self::assertSame(7, $actor->id);
        self::assertSame(Mechanism::TOKEN, $actor->mechanism);
        self::assertInstanceOf(TokenScope::class, $actor->scope);
        self::assertSame(['settings.get@v1'], $actor->scope->capabilities);
    }

    public function testUsingATokenStampsTheRow(): void
    {
        // An operator reading the list has to be able to tell a token in use from one
        // nobody ever presented. The statement has to be the write: the read by hash
        // names last_used_at among its columns, so looking for the column alone would
        // pass even if nothing stamped anything.
        $this->database->queuedRows = [$this->row()];

        $this->authenticator()->actorFor(self::PLAINTEXT);

        $stamps = array_values(array_filter(
            $this->database->statements,
            static fn (array $statement): bool => str_contains((string) $statement[0], 'SET last_used_at'),
        ));

        self::assertCount(1, $stamps);
        self::assertSame(hash('sha256', self::PLAINTEXT), $stamps[0][1][1] ?? null);
    }

    public function testATokenWhoseRowHoldsNoExpiryAtAllDoesNotExpire(): void
    {
        // The column is nullable, and a site that wrote an empty string into it means
        // the same thing a null does: this token was issued without an expiry.
        $this->database->queuedRows = [['expires_at' => ''] + $this->row()];

        $actor = $this->authenticator()->actorFor(self::PLAINTEXT);

        self::assertSame(7, $actor->id);
    }

    public function testTheStoredHashIsTheOnlyThingAskedAbout(): void
    {
        // The plaintext is never stored, so the row is found by its hash and a stolen
        // database holds nothing usable.
        $this->database->queuedRows = [$this->row()];

        $this->authenticator()->actorFor(self::PLAINTEXT);

        self::assertContains(
            hash('sha256', self::PLAINTEXT),
            array_map(static fn (array $s): mixed => $s[1][1] ?? null, $this->database->statements),
        );
    }

    public function testAC3ARevokedTokenIsRefused(): void
    {
        $this->database->queuedRows = [['revoked_at' => '2026-12-01 00:00:00'] + $this->row()];

        $this->expectException(ProblemException::class);
        $this->expectExceptionMessageMatches('/credentials/i');

        $this->authenticator()->actorFor(self::PLAINTEXT);
    }

    public function testAC3AnExpiredTokenIsRefused(): void
    {
        $this->database->queuedRows = [['expires_at' => '2020-01-01 00:00:00'] + $this->row()];

        $this->expectException(ProblemException::class);

        $this->authenticator()->actorFor(self::PLAINTEXT);
    }

    public function testATokenWhoseExpiryIsStillToComeIsUsable(): void
    {
        $this->database->queuedRows = [['expires_at' => '2099-01-01 00:00:00'] + $this->row()];

        self::assertSame(7, $this->authenticator()->actorFor(self::PLAINTEXT)->id);
    }

    public function testATokenWithNoExpiryDoesNotExpire(): void
    {
        $this->database->queuedRows = [['expires_at' => null] + $this->row()];

        self::assertSame(7, $this->authenticator()->actorFor(self::PLAINTEXT)->id);
    }

    public function testATokenNobodyIssuedIsRefused(): void
    {
        $this->database->queuedRows = [];

        $this->expectException(ProblemException::class);

        $this->authenticator()->actorFor('a guess');
    }

    public function testARowCoreCannotReadIsRefusedRatherThanGivenAnEmptyScope(): void
    {
        $brokenRows = [
            ['scopes' => 'not json'],
            ['scopes' => '[]'],
            ['account_id' => '0'],
            ['account_id' => null],
            ['expires_at' => 'not a time'],
        ];

        foreach ($brokenRows as $broken) {
            $this->database = new ScriptedDatabase();
            $this->database->queuedRows = [$broken + $this->row()];

            try {
                $this->authenticator()->actorFor(self::PLAINTEXT);
                self::fail('A row Core cannot read authenticated something: ' . (string) json_encode($broken));
            } catch (ProblemException $refusal) {
                self::assertSame('joos.unauthenticated', $refusal->problemCode());
            }
        }
    }

    private function authenticator(): TokenAuthenticator
    {
        return new TokenAuthenticator(new TokenRepository($this->database));
    }

    /**
     * @return array<string, string|null>
     */
    private function row(): array
    {
        return [
            'id' => '3',
            'token_hash' => hash('sha256', self::PLAINTEXT),
            'label' => 'The integration',
            'account_id' => '7',
            'scopes' => '["settings.get@v1"]',
            'expires_at' => null,
            'last_used_at' => null,
            'revoked_at' => null,
            'created_at' => '2026-12-09 00:00:00',
        ];
    }
}
