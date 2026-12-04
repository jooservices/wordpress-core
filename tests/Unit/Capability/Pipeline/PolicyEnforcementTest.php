<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\PolicyEnforcement;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use PHPUnit\Framework\TestCase;

final class PolicyEnforcementTest extends TestCase
{
    public function testAnActorWhoseWordPressCapabilityIsGrantedContinues(): void
    {
        $actors = new ResolvedActors();
        $authority = new FakeAuthority([2 => ['manage_options']]);
        $stage = new PolicyEnforcement($actors, $authority);
        $context = IdentityFixtures::context('manage_options');
        $actors->remember($context, Actor::authenticated(2, Mechanism::COOKIE));

        self::assertInstanceOf(PolicyStage::class, $stage);
        self::assertNull($stage->process($context));
        self::assertSame(['2:manage_options'], $authority->asked);
    }

    public function testAnActorWhoLacksTheCapabilityIsRefusedWith403AndNoData(): void
    {
        $actors = new ResolvedActors();
        $stage = new PolicyEnforcement($actors, new FakeAuthority([3 => ['read']]));
        $context = IdentityFixtures::context('manage_options');
        $actors->remember($context, Actor::authenticated(3, Mechanism::COOKIE));

        $response = $stage->process($context);

        self::assertSame('joos.forbidden', $response?->problemCode);
        self::assertNull($response->body);
    }

    public function testAPublicCapabilityDoesNotAskWordPress(): void
    {
        $actors = new ResolvedActors();
        $authority = new FakeAuthority([]);
        $stage = new PolicyEnforcement($actors, $authority);
        $context = IdentityFixtures::context('public');
        $actors->remember($context, Actor::anonymous());

        self::assertNull($stage->process($context));
        self::assertSame([], $authority->asked);
    }

    public function testAContextNobodyAuthenticatedFailsClosedWith401(): void
    {
        $authority = new FakeAuthority([1 => ['manage_options']]);
        $stage = new PolicyEnforcement(new ResolvedActors(), $authority);

        $response = $stage->process(IdentityFixtures::context('manage_options'));

        self::assertSame('joos.unauthenticated', $response?->problemCode);
        self::assertSame([], $authority->asked);
    }
}
