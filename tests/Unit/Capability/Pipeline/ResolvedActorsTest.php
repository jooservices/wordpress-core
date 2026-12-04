<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use PHPUnit\Framework\TestCase;

final class ResolvedActorsTest extends TestCase
{
    public function testAnActorIsRememberedForTheContextItWasResolvedFor(): void
    {
        $actors = new ResolvedActors();
        $first = IdentityFixtures::context('read');
        $second = IdentityFixtures::context('read');
        $actor = Actor::authenticated(5, Mechanism::COOKIE);

        self::assertNull($actors->actorFor($first));

        $actors->remember($first, $actor);

        self::assertSame($actor, $actors->actorFor($first));
        self::assertNull($actors->actorFor($second));
    }
}
