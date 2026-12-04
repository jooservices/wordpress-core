<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Identity;

use InvalidArgumentException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use PHPUnit\Framework\TestCase;

final class ActorTest extends TestCase
{
    public function testAnAuthenticatedActorKeepsItsIdAndMechanism(): void
    {
        $actor = Actor::authenticated(7, Mechanism::COOKIE);

        self::assertSame(7, $actor->id);
        self::assertSame(Mechanism::COOKIE, $actor->mechanism);
        self::assertFalse($actor->isAnonymous());
    }

    public function testTheAnonymousActorHasNoIdentity(): void
    {
        $actor = Actor::anonymous();

        self::assertSame(0, $actor->id);
        self::assertSame(Mechanism::ANONYMOUS, $actor->mechanism);
        self::assertTrue($actor->isAnonymous());
    }

    public function testAnAuthenticatedActorNeedsAnIdentity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Actor::authenticated(0, Mechanism::APPLICATION_PASSWORD);
    }

    public function testAnAuthenticatedActorCannotClaimTheAnonymousMechanism(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Actor::authenticated(3, Mechanism::ANONYMOUS);
    }
}
