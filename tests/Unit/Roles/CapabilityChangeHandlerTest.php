<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Roles\CapabilityChangeHandler;
use JOOservices\Core\Roles\EffectiveCapabilitiesCache;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\FakeAuthority;
use PHPUnit\Framework\TestCase;

final class CapabilityChangeHandlerTest extends TestCase
{
    public function testGrantingToARoleAnswersWhatChanged(): void
    {
        $capabilities = new InMemoryCapabilities(['editor' => ['edit_posts']]);
        $handler = $this->grant($capabilities, ['publish_posts']);

        $answer = $handler->handle(['capability' => 'publish_posts', 'role' => 'editor']);

        self::assertSame(
            ['target' => 'role', 'role' => 'editor', 'capability' => 'publish_posts', 'changed' => true],
            $answer,
        );
        self::assertSame(['grant:role:editor:publish_posts'], $capabilities->writes);
        self::assertContains('publish_posts', $capabilities->roles['editor']);
    }

    public function testGrantingWhatTheRoleAlreadyHoldsChangesNothingAndIsNotAFailure(): void
    {
        $capabilities = new InMemoryCapabilities(['editor' => ['publish_posts']]);
        $handler = $this->grant($capabilities, ['publish_posts']);

        $answer = $handler->handle(['capability' => 'publish_posts', 'role' => 'editor']);

        self::assertSame(
            ['target' => 'role', 'role' => 'editor', 'capability' => 'publish_posts', 'changed' => false],
            $answer,
        );
        // Idempotent in the only way that counts: the second call writes nothing.
        self::assertSame([], $capabilities->writes);
    }

    public function testGrantingACapabilityTheCallerDoesNotHoldIsRefused(): void
    {
        $capabilities = new InMemoryCapabilities(['editor' => []]);
        $authority = new FakeAuthority([7 => ['promote_users']]);
        $handler = new CapabilityChangeHandler(
            $capabilities,
            $this->caller(7),
            $authority,
            CapabilityChangeHandler::GRANT,
            new EffectiveCapabilitiesCache(new RecordingCachePort()),
        );

        try {
            $handler->handle(['capability' => 'manage_options', 'role' => 'editor']);
            self::fail('A capability the caller does not hold must not be grantable.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.capability.not_held', $refusal->problemCode());
            self::assertSame(403, $refusal->status());
        }

        // The refusal came before the write, so nothing was escalated.
        self::assertSame([], $capabilities->writes);
        self::assertSame(['7:manage_options'], $authority->asked);
    }

    public function testAnUnauthenticatedDispatchCannotGrant(): void
    {
        $capabilities = new InMemoryCapabilities(['editor' => []]);
        $handler = new CapabilityChangeHandler(
            $capabilities,
            new CallerUnderWay(),
            new FakeAuthority([]),
            CapabilityChangeHandler::GRANT,
            new EffectiveCapabilitiesCache(new RecordingCachePort()),
        );

        try {
            $handler->handle(['capability' => 'edit_posts', 'role' => 'editor']);
            self::fail('A dispatch with no resolved caller must not be able to grant.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.capability.not_held', $refusal->problemCode());
        }
    }

    public function testRevokingDoesNotAskWhetherTheCallerHoldsIt(): void
    {
        $capabilities = new InMemoryCapabilities(['editor' => ['manage_options']]);
        $authority = new FakeAuthority([]);
        $handler = new CapabilityChangeHandler(
            $capabilities,
            $this->caller(7),
            $authority,
            CapabilityChangeHandler::REVOKE,
            new EffectiveCapabilitiesCache(new RecordingCachePort()),
        );

        $answer = $handler->handle(['capability' => 'manage_options', 'role' => 'editor']);

        self::assertSame(
            ['target' => 'role', 'role' => 'editor', 'capability' => 'manage_options', 'changed' => true],
            $answer,
        );
        // Taking a capability away cannot raise anyone, so the holding rule does not apply.
        self::assertSame([], $authority->asked);
        self::assertSame([], $capabilities->roles['editor']);
    }

    public function testRevokingWhatTheRoleDoesNotHoldChangesNothing(): void
    {
        $capabilities = new InMemoryCapabilities(['editor' => ['edit_posts']]);
        $handler = $this->revoke($capabilities);

        $answer = $handler->handle(['capability' => 'manage_options', 'role' => 'editor']);

        self::assertSame(
            ['target' => 'role', 'role' => 'editor', 'capability' => 'manage_options', 'changed' => false],
            $answer,
        );
        self::assertSame([], $capabilities->writes);
    }

    public function testAUserIsChangedInTheirOwnRightAndTheirRolesAreLeftAlone(): void
    {
        $capabilities = new InMemoryCapabilities(['editor' => []], [12 => []]);
        $handler = $this->grant($capabilities, ['edit_posts']);

        $answer = $handler->handle(['capability' => 'edit_posts', 'user' => 12]);

        self::assertSame(
            ['target' => 'user', 'user' => 12, 'capability' => 'edit_posts', 'changed' => true],
            $answer,
        );
        self::assertSame(['grant:user:12:edit_posts'], $capabilities->writes);
        self::assertSame([], $capabilities->roles['editor']);
    }

    public function testRevokingFromAUserTouchesOnlyTheirOwnCapabilities(): void
    {
        $capabilities = new InMemoryCapabilities([], [12 => ['edit_posts']]);
        $handler = $this->revoke($capabilities);

        $answer = $handler->handle(['capability' => 'edit_posts', 'user' => 12]);

        self::assertSame(
            ['target' => 'user', 'user' => 12, 'capability' => 'edit_posts', 'changed' => true],
            $answer,
        );
        self::assertSame(['revoke:user:12:edit_posts'], $capabilities->writes);
        self::assertSame([], $capabilities->users[12]);
    }

    public function testARoleTheSiteDoesNotHaveIsNotFound(): void
    {
        $handler = $this->grant(new InMemoryCapabilities(), ['edit_posts']);

        try {
            $handler->handle(['capability' => 'edit_posts', 'role' => 'nobody']);
            self::fail('The handler must refuse this.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.not_found', $refusal->problemCode());
        }
    }

    public function testAUserTheSiteDoesNotHaveIsNotFound(): void
    {
        $handler = $this->grant(new InMemoryCapabilities(), ['edit_posts']);

        try {
            $handler->handle(['capability' => 'edit_posts', 'user' => 404]);
            self::fail('The handler must refuse this.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.not_found', $refusal->problemCode());
        }
    }

    public function testNamingNeitherARoleNorAUserIsRefusedAsValidation(): void
    {
        $handler = $this->grant(new InMemoryCapabilities(), ['edit_posts']);

        try {
            $handler->handle(['capability' => 'edit_posts']);
            self::fail('A change with no target must be refused.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
            self::assertSame('/role', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testNamingBothARoleAndAUserIsRefused(): void
    {
        $handler = $this->grant(new InMemoryCapabilities(['editor' => []], [12 => []]), ['edit_posts']);

        try {
            $handler->handle(['capability' => 'edit_posts', 'role' => 'editor', 'user' => 12]);
            self::fail('The handler must refuse this.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
        }
    }

    public function testAUserThatIsNotAPositiveWholeNumberIsRefused(): void
    {
        $handler = $this->grant(new InMemoryCapabilities(), ['edit_posts']);

        try {
            $handler->handle(['capability' => 'edit_posts', 'user' => 0]);
            self::fail('A user id below one must be refused.');
        } catch (ProblemException $refusal) {
            self::assertSame('/user', $refusal->fieldErrors()[0]->path());
        }
    }

    public function testAUserOfTheWrongTypeIsRefused(): void
    {
        $handler = $this->grant(new InMemoryCapabilities(), ['edit_posts']);

        try {
            $handler->handle(['capability' => 'edit_posts', 'user' => '12']);
            self::fail('The handler must refuse this.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
        }
    }

    public function testAnInputThatIsNotAnObjectIsAFaultAndNotARefusal(): void
    {
        $handler = $this->grant(new InMemoryCapabilities(), ['edit_posts']);

        try {
            $handler->handle('edit_posts');
            self::fail('The handler must refuse this.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
        }
    }

    /**
     * @param list<string> $held what the caller holds, so a grant of it is allowed
     */
    private function grant(InMemoryCapabilities $capabilities, array $held): CapabilityChangeHandler
    {
        return new CapabilityChangeHandler(
            $capabilities,
            $this->caller(7),
            new FakeAuthority([7 => $held]),
            CapabilityChangeHandler::GRANT,
            new EffectiveCapabilitiesCache(new RecordingCachePort()),
        );
    }

    private function revoke(InMemoryCapabilities $capabilities): CapabilityChangeHandler
    {
        return new CapabilityChangeHandler(
            $capabilities,
            $this->caller(7),
            new FakeAuthority([]),
            CapabilityChangeHandler::REVOKE,
            new EffectiveCapabilitiesCache(new RecordingCachePort()),
        );
    }

    private function caller(int $id): CallerUnderWay
    {
        $caller = new CallerUnderWay();
        $caller->is(Actor::authenticated($id, Mechanism::COOKIE));

        return $caller;
    }
}
