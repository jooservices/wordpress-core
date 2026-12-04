<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\ActorAuthentication;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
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
        $stage = new ActorAuthentication(new FakeActorResolver($actor), $actors);
        $context = IdentityFixtures::context('manage_options');

        self::assertInstanceOf(AuthenticationStage::class, $stage);
        self::assertNull($stage->process($context));
        self::assertSame($actor, $actors->actorFor($context));
    }

    public function testAnAnonymousRequestToAPrivateCapabilityIsRefusedWith401(): void
    {
        $actors = new ResolvedActors();
        $stage = new ActorAuthentication(new FakeActorResolver(Actor::anonymous()), $actors);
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
        $stage = new ActorAuthentication(new FakeActorResolver(Actor::anonymous()), $actors);
        $context = IdentityFixtures::context('public');

        self::assertNull($stage->process($context));
        self::assertTrue($actors->actorFor($context)?->isAnonymous());
    }

    public function testCredentialsThePresenterGotWrongAreNotTreatedAsAnonymous(): void
    {
        $stage = new ActorAuthentication(
            new FakeActorResolver(Actor::anonymous(), new ProblemException('joos.unauthenticated')),
            new ResolvedActors(),
        );

        $this->expectException(ProblemException::class);

        $stage->process(IdentityFixtures::context('public'));
    }
}
