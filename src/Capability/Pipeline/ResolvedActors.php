<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\Actor;
use WeakMap;

/**
 * Carries the actor from the authentication stage to the stages after it. It is keyed by
 * the dispatch's own context, so one request's actor can never be read by another, and it
 * lets go of an entry when the context does. The context itself stays as the ports left it.
 */
final class ResolvedActors
{
    /** @var WeakMap<PipelineContext, Actor> */
    private WeakMap $actors;

    public function __construct()
    {
        $this->actors = new WeakMap();
    }

    public function remember(PipelineContext $context, Actor $actor): void
    {
        $this->actors[$context] = $actor;
    }

    public function actorFor(PipelineContext $context): ?Actor
    {
        return $this->actors[$context] ?? null;
    }
}
