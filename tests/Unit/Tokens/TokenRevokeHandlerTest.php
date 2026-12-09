<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tokens;

use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Persistence\Repository\TokenRepository;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use JOOservices\Core\Tokens\TokenRevokeHandler;
use PHPUnit\Framework\TestCase;

/**
 * token.revoke@v1: a token stops working, named by its identifier and never by itself.
 */
final class TokenRevokeHandlerTest extends TestCase
{
    private ScriptedDatabase $database;

    private CallerUnderWay $caller;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->caller = new CallerUnderWay();
        $this->caller->is(Actor::authenticated(7, Mechanism::COOKIE));
    }

    public function testAC3ATokenIsRevokedByItsIdentifier(): void
    {
        $this->database->queuedRows = [['id' => '3', 'token_hash' => 'the hash']];

        $answer = $this->handler()->handle(['id' => 3]);

        self::assertSame(['id' => 3, 'revoked' => true], $answer);
        $revoke = $this->database->statements[1] ?? null;
        self::assertIsArray($revoke);
        self::assertStringContainsString('revoked_at', (string) $revoke[0]);
        self::assertContains('the hash', $revoke[1]);
    }

    public function testATokenAlreadyRevokedAnswersThatThisCallDidNotRevokeIt(): void
    {
        // The state afterwards is the same either way, which is what makes a repeat safe;
        // the answer still says which call did it.
        $this->database->queuedRows = [['id' => '3', 'token_hash' => 'the hash']];
        $this->database->affectedSequence = [0];

        self::assertSame(['id' => 3, 'revoked' => false], $this->handler()->handle(['id' => 3]));
    }

    public function testATokenTheSiteDoesNotHaveIsNotFound(): void
    {
        $this->database->queuedRows = [];

        try {
            $this->handler()->handle(['id' => 404]);
            self::fail('A token nobody issued was revoked.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.not_found', $refusal->problemCode());
        }
    }

    public function testARowWithNoHashIsAFaultRatherThanASuccess(): void
    {
        foreach ([null, ''] as $hash) {
            $this->database = new ScriptedDatabase();
            $this->database->queuedRows = [['id' => '3', 'token_hash' => $hash]];

            try {
                $this->handler()->handle(['id' => 3]);
                self::fail('A row Core cannot read answered a revocation.');
            } catch (ProblemException $refusal) {
                self::assertSame('joos.internal', $refusal->problemCode());
            }
        }
    }

    public function testARowWithNoHashAtAllIsAFaultToo(): void
    {
        $this->database->queuedRows = [['id' => '3']];

        try {
            $this->handler()->handle(['id' => 3]);
            self::fail('A row Core cannot read answered a revocation.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
        }
    }

    public function testAnIdentifierTheSchemaWouldHaveRefusedIsAFault(): void
    {
        // The schema vouches for it, so anything else here is a dispatch that ran without
        // validation rather than a caller mistake.
        foreach ([[], ['id' => 'three'], ['id' => 0]] as $input) {
            try {
                $this->handler()->handle($input);
                self::fail('An identifier the schema refuses was accepted.');
            } catch (ProblemException $refusal) {
                self::assertSame('joos.internal', $refusal->problemCode());
            }
        }
    }

    public function testAnInputThatIsNotEvenAnObjectIsAFault(): void
    {
        try {
            $this->handler()->handle('not an object');
            self::fail('An input that is not an object was accepted.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
        }
    }

    public function testADispatchWithNoCallerRevokesNothing(): void
    {
        $handler = new TokenRevokeHandler(
            new TokenRepository($this->database, new ArrayCache()),
            new CallerUnderWay(),
        );

        $this->expectException(ProblemException::class);

        $handler->handle(['id' => 3]);
    }

    public function testAnAnonymousCallerRevokesNothing(): void
    {
        $caller = new CallerUnderWay();
        $caller->is(Actor::anonymous());
        $handler = new TokenRevokeHandler(new TokenRepository($this->database, new ArrayCache()), $caller);

        $this->expectException(ProblemException::class);

        $handler->handle(['id' => 3]);
    }

    private function handler(): TokenRevokeHandler
    {
        return new TokenRevokeHandler(new TokenRepository($this->database, new ArrayCache()), $this->caller);
    }
}
