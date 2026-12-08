<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\FieldPolicy;
use JOOservices\Core\Capability\Contract\FieldRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Pipeline\ActorAuthentication;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\FieldPolicyExecution;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\PolicyEnforcement;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use PHPUnit\Framework\TestCase;

/**
 * The how-to-verify of JOOWP-92 without WordPress: one capability dispatched as an
 * administrator, a subscriber and an anonymous caller, through the real dispatcher.
 */
final class AuthenticationAndPolicyChainTest extends TestCase
{
    private const SECRET = 'the-administrators-secret';

    public function testTheSameCapabilityAnswersEachActorDifferentlyAndEveryAnswerIsAudited(): void
    {
        $administrator = $this->dispatch(Actor::authenticated(1, Mechanism::COOKIE), 'profile.get@v1');
        $subscriber = $this->dispatch(Actor::authenticated(2, Mechanism::APPLICATION_PASSWORD), 'profile.get@v1');
        $anonymous = $this->dispatch(Actor::anonymous(), 'profile.get@v1');

        self::assertSame(['name' => 'Ada', 'secret' => self::SECRET], $administrator['response']->body);
        self::assertSame(['name' => 'Ada'], $subscriber['response']->body);
        self::assertSame('joos.unauthenticated', $anonymous['response']->problemCode);
        self::assertSame(0, $anonymous['execution']->runs);

        self::assertSame(
            [['capability' => 'profile.get@v1', 'actor' => 1, 'mechanism' => 'cookie', 'code' => null]],
            self::identities($administrator),
        );
        self::assertSame(
            [['capability' => 'profile.get@v1', 'actor' => 2, 'mechanism' => 'application_password', 'code' => null]],
            self::identities($subscriber),
        );
        self::assertSame(
            [[
                'capability' => 'profile.get@v1',
                'actor' => 0,
                'mechanism' => 'anonymous',
                'code' => 'joos.unauthenticated',
            ]],
            self::identities($anonymous),
        );
    }

    public function testEachDispatchIsAuditedUnderItsOwnRequestIdAndItsOwnDuration(): void
    {
        $first = $this->dispatch(Actor::authenticated(1, Mechanism::COOKIE), 'profile.get@v1');
        $second = $this->dispatch(Actor::authenticated(1, Mechanism::COOKIE), 'profile.get@v1');

        $one = $first['audit']->rows[0];
        $other = $second['audit']->rows[0];

        // Two identical requests are two attempts: an audit trail that cannot tell them
        // apart cannot answer which one a caller is asking about.
        self::assertNotSame($one['requestId'], $other['requestId']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $one['requestId']);
        self::assertGreaterThan(0, $one['microseconds']);
    }

    /**
     * @param array{audit: ActorRecordingAudit, ...} $outcome
     *
     * @return list<array{capability: string, actor: ?int, mechanism: ?string, code: ?string}>
     */
    private static function identities(array $outcome): array
    {
        return array_map(
            static fn (array $row): array => [
                'capability' => $row['capability'],
                'actor' => $row['actor'],
                'mechanism' => $row['mechanism'],
                'code' => $row['code'],
            ],
            $outcome['audit']->rows,
        );
    }

    public function testAForbiddenActorGetsNoPartOfTheResultAndExecutionNeverRuns(): void
    {
        $outcome = $this->dispatch(Actor::authenticated(2, Mechanism::COOKIE), 'profile.admin@v1');

        self::assertSame('joos.forbidden', $outcome['response']->problemCode);
        self::assertNull($outcome['response']->body);
        self::assertSame(0, $outcome['execution']->runs);
        self::assertStringNotContainsString(self::SECRET, (string) json_encode($outcome['response']));
        self::assertStringNotContainsString('Ada', (string) json_encode($outcome['response']));
        self::assertSame('joos.forbidden', $outcome['audit']->rows[0]['code']);
        self::assertSame(2, $outcome['audit']->rows[0]['actor']);
    }

    /**
     * @return array{response: PipelineResponse, execution: FixedExecution, audit: ActorRecordingAudit}
     */
    private function dispatch(Actor $actor, string $key): array
    {
        $actors = new ResolvedActors();
        $authority = new FakeAuthority([1 => ['read', 'manage_options'], 2 => ['read']]);
        $execution = new FixedExecution(PipelineResponse::success(['name' => 'Ada', 'secret' => self::SECRET]));
        $audit = new ActorRecordingAudit($actors);
        $fieldPolicy = new FieldPolicy(new FieldRule('secret', new PolicyRequirement('manage_options')));
        $registry = new CapabilityRegistry();
        $registry->register(IdentityFixtures::contract('read', $fieldPolicy), IdentityFixtures::handlerContainer());
        $registry->register(
            IdentityFixtures::contract('manage_options', $fieldPolicy, 'profile.admin@v1'),
            IdentityFixtures::handlerContainer(),
        );

        $dispatcher = new CapabilityDispatcher(
            $registry,
            new ActorAuthentication(new FakeActorResolver($actor), $actors, new CallerUnderWay()),
            new PassValidation(),
            new PolicyEnforcement($actors, $authority),
            new FieldPolicyExecution($execution, $actors, $authority),
            $audit,
        );

        return [
            'response' => $dispatcher->dispatch(CapabilityKey::fromString($key), []),
            'execution' => $execution,
            'audit' => $audit,
        ];
    }
}
