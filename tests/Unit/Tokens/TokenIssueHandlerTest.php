<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tokens;

use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Identity\TokenAuthenticator;
use JOOservices\Core\Identity\TokenScope;
use JOOservices\Core\Persistence\Repository\TokenRepository;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\IdentityFixtures;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * token.issue@v1: what is answered, what is stored, and what is refused.
 */
final class TokenIssueHandlerTest extends TestCase
{
    private ScriptedDatabase $database;

    private CallerUnderWay $caller;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->caller = new CallerUnderWay();
        $this->caller->is(Actor::authenticated(7, Mechanism::COOKIE));
    }

    public function testAC1TheTokenIsAnsweredOnceAndOnlyItsHashIsStored(): void
    {
        $this->database->queuedRows = [['id' => '3']];

        $answer = $this->handler()->handle(['label' => 'The integration', 'capabilities' => ['profile.get@v1']]);

        self::assertIsArray($answer);
        $token = $answer['token'] ?? null;
        self::assertIsString($token);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame(3, $answer['id'] ?? null);
        self::assertSame(['profile.get@v1'], $answer['capabilities'] ?? null);
        self::assertArrayHasKey('expires_at', $answer);
        self::assertNull($answer['expires_at']);

        // What reached the table is the hash and the scope, and the plaintext is in no
        // statement at all.
        $written = $this->database->statements[0][1] ?? [];
        self::assertContains(TokenAuthenticator::hash($token), $written);
        self::assertContains('["profile.get@v1"]', $written);

        foreach ($this->database->statements as $statement) {
            self::assertStringNotContainsString($token, (string) json_encode($statement));
        }
    }

    public function testAC1AnExpiryIsCountedFromNow(): void
    {
        $this->database->queuedRows = [['id' => '3']];

        $answer = $this->handler()->handle([
            'label' => 'A month',
            'capabilities' => ['profile.get@v1'],
            'expires_in_days' => 30,
        ]);

        self::assertIsArray($answer);
        $expiresAt = $answer['expires_at'] ?? null;
        self::assertIsString($expiresAt);
        $seconds = strtotime($expiresAt . ' UTC') - time();
        self::assertGreaterThan(29 * 86400, $seconds);
        self::assertLessThanOrEqual(30 * 86400, $seconds);
    }

    public function testTheTokenBelongsToTheCallerAndToNobodyElse(): void
    {
        // A token that could be issued for another account would be a way to hand on an
        // account rather than to scope one.
        $this->database->queuedRows = [['id' => '3']];

        $this->handler()->handle(['label' => 'Mine', 'capabilities' => ['profile.get@v1']]);

        self::assertContains(7, $this->database->statements[0][1] ?? []);
    }

    public function testACapabilityThisInstallationDoesNotRegisterIsRefusedByField(): void
    {
        // A token naming an operation that does not exist is a token nobody can explain,
        // and the caller is told which entry of its list is the problem.
        try {
            $this->handler()->handle(['label' => 'Wrong', 'capabilities' => ['profile.get@v1', 'nothing.here@v1']]);
            self::fail('A capability nobody registers was put in a scope.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
            self::assertSame('/capabilities/1', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testANameThatIsNotACapabilityKeyIsRefusedByField(): void
    {
        try {
            $this->handler()->handle(['label' => 'Wrong', 'capabilities' => ['profile.get']]);
            self::fail('A name that is not a capability key was put in a scope.');
        } catch (ProblemException $refusal) {
            self::assertSame('/capabilities/0', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testAScopeThatNamesNothingUsableIsRefused(): void
    {
        try {
            $this->handler()->handle(['label' => 'Empty', 'capabilities' => []]);
            self::fail('A token was issued for nothing at all.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
            self::assertSame('/capabilities', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testAnEntryThatIsNotEvenAStringIsRefusedByField(): void
    {
        try {
            $this->handler()->handle(['label' => 'Wrong', 'capabilities' => [7]]);
            self::fail('A scope entry that is not a string was accepted.');
        } catch (ProblemException $refusal) {
            self::assertSame('/capabilities/0', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testADispatchWithNoCallerIssuesNothing(): void
    {
        $handler = new \JOOservices\Core\Tokens\TokenIssueHandler(
            new TokenRepository($this->database),
            $this->registry(),
            new CallerUnderWay(),
        );

        $this->expectException(ProblemException::class);

        $handler->handle(['label' => 'Nobody', 'capabilities' => ['profile.get@v1']]);
    }

    public function testAnAnonymousCallerIssuesNothing(): void
    {
        $caller = new CallerUnderWay();
        $caller->is(Actor::anonymous());
        $handler = new \JOOservices\Core\Tokens\TokenIssueHandler(
            new TokenRepository($this->database),
            $this->registry(),
            $caller,
        );

        $this->expectException(ProblemException::class);

        $handler->handle(['label' => 'Nobody', 'capabilities' => ['profile.get@v1']]);
    }

    public function testAScopeThatIsNotEvenAListIsRefusedAtItsFirstEntry(): void
    {
        // The schema asks for a list. A dispatch that ran without it still has to be
        // refused rather than reported against a pointer nobody can read.
        try {
            $this->handler()->handle(['label' => 'Wrong', 'capabilities' => ['first' => 'profile.get']]);
            self::fail('A scope that is not a list was accepted.');
        } catch (ProblemException $refusal) {
            self::assertSame('/capabilities/0', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testAnInputThatIsNotEvenAnObjectIsRefusedAsAnEmptyScope(): void
    {
        // The schema asks for an object. A dispatch that ran without it is refused for
        // what it is missing rather than reaching the table.
        try {
            $this->handler()->handle('not an object');
            self::fail('An input that is not an object was accepted.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
        }
    }

    public function testALabelThatIsNotTextIsStoredAsNoLabel(): void
    {
        // The schema asks for a string, so this is a dispatch that ran without it: the
        // token is still the caller's and the label is simply empty.
        $this->database->queuedRows = [['id' => '3']];

        $answer = $this->handler()->handle(['label' => 7, 'capabilities' => ['profile.get@v1']]);

        self::assertIsArray($answer);
        self::assertSame('', $answer['label'] ?? null);
    }

    public function testAWriteThatStoredNothingIsAFault(): void
    {
        // The hash of 32 random bytes colliding with a stored one is not a case a caller
        // can produce, so a write that did not store is the site's problem.
        $this->database->affected = 0;

        try {
            $this->handler()->handle(['label' => 'Lost', 'capabilities' => ['profile.get@v1']]);
            self::fail('A token nobody stored was answered.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
        }
    }

    public function testARowThatCannotBeReadBackIsAFault(): void
    {
        $this->database->queuedRows = [];

        try {
            $this->handler()->handle(['label' => 'Lost', 'capabilities' => ['profile.get@v1']]);
            self::fail('A token with no identifier was answered.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
        }
    }

    public function testATokenIssuesInsideItsOwnScopeAndNeverBeyondIt(): void
    {
        // A token holding nothing but the right to issue could otherwise mint one
        // holding everything its account may do, which would make every scope exactly
        // as narrow as the account.
        $this->caller->is(Actor::byToken(7, new TokenScope(['token.issue@v1'])));

        try {
            $this->handler()->handle(['label' => 'Wider', 'capabilities' => ['profile.get@v1']]);
            self::fail('A token handed on a capability it does not hold.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.token.out_of_scope', $refusal->problemCode());
            self::assertSame('/capabilities', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testATokenMayHandOnWhatItHolds(): void
    {
        // Narrowing is the point of delegation: the child may hold any part of what the
        // parent holds, which is how an integration passes on less than it has.
        $this->caller->is(Actor::byToken(7, new TokenScope(['token.issue@v1', 'profile.get@v1'])));
        $this->database->queuedRows = [['id' => '3']];

        $answer = $this->handler()->handle(['label' => 'Narrower', 'capabilities' => ['profile.get@v1']]);

        self::assertIsArray($answer);
        self::assertSame(['profile.get@v1'], $answer['capabilities'] ?? null);
    }

    public function testACallerThatProvedItsIdentityWithoutATokenIsBoundedByItsAccount(): void
    {
        // An application password, the cookie and WP-CLI hold the account itself, so
        // what they may hand out is what the account may do, and the policy stage asks
        // WordPress about that on every call the token makes.
        $this->caller->is(Actor::authenticated(7, Mechanism::APPLICATION_PASSWORD));
        $this->database->queuedRows = [['id' => '3']];

        $answer = $this->handler()->handle(['label' => 'From a password', 'capabilities' => ['profile.get@v1']]);

        self::assertIsArray($answer);
        self::assertSame(['profile.get@v1'], $answer['capabilities'] ?? null);
    }

    private function handler(): \JOOservices\Core\Tokens\TokenIssueHandler
    {
        return new \JOOservices\Core\Tokens\TokenIssueHandler(
            new TokenRepository($this->database),
            $this->registry(),
            $this->caller,
        );
    }

    private function registry(): CapabilityRegistry
    {
        $registry = new CapabilityRegistry();
        $handlers = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                return new StaticCapabilityHandler([]);
            }

            public function has(string $id): bool
            {
                return true;
            }
        };
        $registry->register(IdentityFixtures::contract('manage_options'), $handlers);
        $registry->register(IdentityFixtures::contract('exist', null, 'token.issue@v1'), $handlers);

        return $registry;
    }
}
