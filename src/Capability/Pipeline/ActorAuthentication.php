<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\ActorResolver;

final class ActorAuthentication implements AuthenticationStage
{
    public function __construct(
        private readonly ActorResolver $resolver,
        private readonly ResolvedActors $actors,
        private readonly CallerUnderWay $caller,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        $actor = $this->resolver->resolve();
        $this->actors->remember($context, $actor);
        // The stages read the actor from the context they are given; a handler has no
        // context, so the few that must know the caller read it here.
        $this->caller->is($actor);

        if ($actor->isAnonymous() && !PublicAccess::allows($context->capability)) {
            return PipelineResponse::refusal('joos.unauthenticated');
        }

        return null;
    }
}
