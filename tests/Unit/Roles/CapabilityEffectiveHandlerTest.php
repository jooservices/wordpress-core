<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Roles\CapabilityEffectiveHandler;
use JOOservices\Core\Roles\EffectiveCapabilitiesCache;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\FakeAuthority;
use PHPUnit\Framework\TestCase;

/**
 * capability.effective@v1: what one user holds in effect, who may ask it, and what the
 * cache does between two reads.
 */
final class CapabilityEffectiveHandlerTest extends TestCase
{
    public function testAC1EachCapabilityIsAnsweredWithWhereItComesFrom(): void
    {
        $capabilities = new InMemoryCapabilities([], [], [
            7 => ['edit_posts' => 'role', 'manage_options' => 'user', 'use_widget' => 'filter'],
        ]);

        $answer = $this->handler($capabilities)->handle([]);

        self::assertSame(
            [
                'user' => 7,
                'capabilities' => [
                    'edit_posts' => 'role',
                    'manage_options' => 'user',
                    'use_widget' => 'filter',
                ],
            ],
            $answer,
        );
    }

    public function testAC3ACallerReadsItselfWithoutThePolicyAnotherUserNeeds(): void
    {
        $capabilities = new InMemoryCapabilities([], [], [7 => ['read' => 'role']]);
        // The authority grants the caller nothing at all: reading itself must still work.
        $authority = new FakeAuthority([]);

        $answer = $this->handler($capabilities, $authority)->handle([]);

        self::assertSame(['user' => 7, 'capabilities' => ['read' => 'role']], $answer);
        self::assertSame([], $authority->asked, 'Reading itself must ask no policy question.');
    }

    public function testAC3ReadingAnotherUserNeedsListUsersAndIsRefusedWithoutIt(): void
    {
        $capabilities = new InMemoryCapabilities([], [], [7 => ['read' => 'role'], 9 => ['read' => 'role']]);
        $authority = new FakeAuthority([]);

        try {
            $this->handler($capabilities, $authority)->handle(['user' => 9]);
            self::fail('Reading another user without list_users must be refused.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.forbidden', $refusal->problemCode());
        }

        self::assertSame(['7:list_users'], $authority->asked);
    }

    public function testAC3ReadingAnotherUserSucceedsWithListUsers(): void
    {
        $capabilities = new InMemoryCapabilities([], [], [9 => ['read' => 'role']]);
        $authority = new FakeAuthority([7 => ['list_users']]);

        $answer = $this->handler($capabilities, $authority)->handle(['user' => 9]);

        self::assertSame(['user' => 9, 'capabilities' => ['read' => 'role']], $answer);
    }

    public function testAC4TheSecondReadComesFromTheCacheAndAWriteDropsIt(): void
    {
        $port = new RecordingCachePort();
        $cache = new EffectiveCapabilitiesCache($port);
        $capabilities = new InMemoryCapabilities([], [], [7 => ['read' => 'role']]);
        $handler = $this->handler($capabilities, null, $cache);

        $handler->handle([]);
        // The site changes underneath, which only the cache can hide.
        $capabilities->effective[7] = ['read' => 'role', 'edit_posts' => 'role'];

        self::assertSame(['read' => 'role'], self::capabilitiesOf($handler->handle([])));

        $cache->invalidate();

        self::assertSame(['joos_effective_capabilities'], $port->invalidated);
        self::assertSame(
            ['read' => 'role', 'edit_posts' => 'role'],
            self::capabilitiesOf($handler->handle([])),
        );
    }

    public function testACachedEntryOfTheWrongShapeIsReadAsAMiss(): void
    {
        $port = new RecordingCachePort();
        // Something else wrote under this group: it is not an answer about a user, so
        // the read recomputes rather than trusting it.
        $port->set('joos_effective_capabilities', '7', ['edit_posts' => 'somewhere else']);
        $capabilities = new InMemoryCapabilities([], [], [7 => ['read' => 'role']]);

        $answer = $this->handler($capabilities, null, new EffectiveCapabilitiesCache($port))->handle([]);

        self::assertSame(['read' => 'role'], self::capabilitiesOf($answer));
    }

    public function testACachedEntryWhoseCapabilityIsNotANameIsReadAsAMiss(): void
    {
        // A list rather than a map of names is not an answer about a user either: the
        // entry decides nothing and the read recomputes.
        $port = new RecordingCachePort();
        $port->set('joos_effective_capabilities', '7', [0 => 'role']);
        $capabilities = new InMemoryCapabilities([], [], [7 => ['read' => 'role']]);

        $answer = $this->handler($capabilities, null, new EffectiveCapabilitiesCache($port))->handle([]);

        self::assertSame(['read' => 'role'], self::capabilitiesOf($answer));
    }

    public function testAUserTheSiteDoesNotHaveIsNotFound(): void
    {
        $handler = $this->handler(new InMemoryCapabilities(), new FakeAuthority([7 => ['list_users']]));

        $this->expectException(ProblemException::class);

        $handler->handle(['user' => 404]);
    }

    public function testAUserWithNoCapabilitiesAnswersAnEmptyObjectRatherThanAnEmptyList(): void
    {
        $handler = $this->handler(new InMemoryCapabilities([], [], [7 => []]));

        $answer = $handler->handle([]);

        // An empty PHP array encodes as a JSON array, and the schema asks for an object.
        self::assertIsArray($answer);
        self::assertEquals(new \stdClass(), $answer['capabilities']);
    }

    public function testADispatchWithNoResolvedCallerIsRefused(): void
    {
        $handler = new CapabilityEffectiveHandler(
            new InMemoryCapabilities([], [], [7 => ['read' => 'role']]),
            new EffectiveCapabilitiesCache(new RecordingCachePort()),
            new CallerUnderWay(),
            new FakeAuthority([]),
        );

        try {
            $handler->handle([]);
            self::fail('A handler reached without a caller must not answer.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.forbidden', $refusal->problemCode());
        }
    }

    public function testAUserTheSchemaWouldHaveRefusedIsAFault(): void
    {
        $handler = $this->handler(new InMemoryCapabilities([], [], [7 => []]));

        foreach ([['user' => 0], ['user' => 'seven'], ['user' => -1], ['user' => null]] as $input) {
            try {
                $handler->handle($input);
                self::fail('An input the schema would have refused must be a fault.');
            } catch (ProblemException $fault) {
                self::assertSame('joos.internal', $fault->problemCode());
            }
        }
    }

    public function testAUserIdArrivingAsDigitsIsTheUserItNames(): void
    {
        // A REST query string sends every value as text.
        $capabilities = new InMemoryCapabilities([], [], [9 => ['read' => 'role']]);
        $handler = $this->handler($capabilities, new FakeAuthority([7 => ['list_users']]));

        $answer = $handler->handle(['user' => '9']);

        self::assertIsArray($answer);
        self::assertSame(9, $answer['user']);
    }

    /**
     * The capability map of one answer.
     *
     * @return array<string, string>
     */
    private static function capabilitiesOf(mixed $answer): array
    {
        self::assertIsArray($answer);
        $capabilities = $answer['capabilities'] ?? null;
        self::assertIsArray($capabilities);

        /** @var array<string, string> $capabilities */
        return $capabilities;
    }

    private function handler(
        InMemoryCapabilities $capabilities,
        ?FakeAuthority $authority = null,
        ?EffectiveCapabilitiesCache $cache = null,
    ): CapabilityEffectiveHandler {
        $caller = new CallerUnderWay();
        $caller->is(Actor::authenticated(7, Mechanism::COOKIE));

        return new CapabilityEffectiveHandler(
            $capabilities,
            $cache ?? new EffectiveCapabilitiesCache(new RecordingCachePort()),
            $caller,
            $authority ?? new FakeAuthority([7 => ['list_users']]),
        );
    }
}
