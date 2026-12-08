<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\ActorResolver;

/**
 * Counts how often a meta check asks who the caller is. An ordinary key must not ask.
 */
final class RecordingActorResolver implements ActorResolver
{
    public int $resolves = 0;

    private readonly Actor $actor;

    public function __construct(?Actor $actor = null)
    {
        $this->actor = $actor ?? Actor::anonymous();
    }

    public function resolve(): Actor
    {
        $this->resolves++;

        return $this->actor;
    }
}
