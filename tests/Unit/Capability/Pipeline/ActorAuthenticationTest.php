<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\ActorAuthentication;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use PHPUnit\Framework\TestCase;

final class ActorAuthenticationTest extends TestCase
{
    public function testAnAuthenticatedActorIsRecordedAndTheChainContinues(): void
    {
        $actors = new ResolvedActors();
        $actor = Actor::authenticated(2, Mechanism::APPLICATION_PASSWORD);
        $caller = new CallerUnderWay();
        $stage = new ActorAuthentication(new FakeActorResolver($actor), $actors, $caller);
        $context = IdentityFixtures::context('manage_options');

        self::assertInstanceOf(AuthenticationStage::class, $stage);
        self::assertNull($stage->process($context));
        self::assertSame($actor, $actors->actorFor($context));
        // The handlers that must know the caller read it from here, not from their input.
        self::assertSame($actor, $caller->actor());
    }

    public function testACallerIsNotKnownBeforeAuthenticationHasRun(): void
    {
        $caller = new CallerUnderWay();

        self::assertNull($caller->actor());
    }

    public function testTheAnonymousCallerIsRecordedAsTheCallerToo(): void
    {
        $caller = new CallerUnderWay();
        $stage = new ActorAuthentication(
            new FakeActorResolver(Actor::anonymous()),
            new ResolvedActors(),
            $caller,
        );

        self::assertNull($stage->process(IdentityFixtures::context('public')));
        self::assertTrue($caller->actor()?->isAnonymous());
    }

    public function testAnAnonymousRequestToAPrivateCapabilityIsRefusedWith401(): void
    {
        $actors = new ResolvedActors();
        $stage = new ActorAuthentication(
            new FakeActorResolver(Actor::anonymous()),
            $actors,
            new CallerUnderWay(),
        );
        $context = IdentityFixtures::context('read');

        $response = $stage->process($context);

        self::assertSame('joos.unauthenticated', $response?->problemCode);
        self::assertNull($response->body);
        self::assertSame(401, (new ProblemException('joos.unauthenticated'))->status());
        self::assertTrue($actors->actorFor($context)?->isAnonymous());
    }

    public function testAnAnonymousRequestToAPublicCapabilityContinuesAsTheAnonymousActor(): void
    {
        $actors = new ResolvedActors();
        $stage = new ActorAuthentication(
            new FakeActorResolver(Actor::anonymous()),
            $actors,
            new CallerUnderWay(),
        );
        $context = IdentityFixtures::context('public');

        self::assertNull($stage->process($context));
        self::assertTrue($actors->actorFor($context)?->isAnonymous());
    }

    public function testCredentialsThePresenterGotWrongAreNotTreatedAsAnonymous(): void
    {
        $stage = new ActorAuthentication(
            new FakeActorResolver(Actor::anonymous(), new ProblemException('joos.unauthenticated')),
            new ResolvedActors(),
            new CallerUnderWay(),
        );

        $this->expectException(ProblemException::class);

        $stage->process(IdentityFixtures::context('public'));
    }
}
