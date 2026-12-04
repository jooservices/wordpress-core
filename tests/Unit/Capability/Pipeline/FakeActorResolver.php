<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\ActorResolver;
use Throwable;

final class FakeActorResolver implements ActorResolver
{
    public function __construct(private readonly Actor $actor, private readonly ?Throwable $failure = null)
    {
    }

    public function resolve(): Actor
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->actor;
    }
}
