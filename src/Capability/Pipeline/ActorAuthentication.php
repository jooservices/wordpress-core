<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\ActorResolver;

final class ActorAuthentication implements AuthenticationStage
{
    public function __construct(
        private readonly ActorResolver $resolver,
        private readonly ResolvedActors $actors,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        $actor = $this->resolver->resolve();
        $this->actors->remember($context, $actor);

        if ($actor->isAnonymous() && !PublicAccess::allows($context->capability)) {
            return PipelineResponse::refusal('joos.unauthenticated');
        }

        return null;
    }
}
