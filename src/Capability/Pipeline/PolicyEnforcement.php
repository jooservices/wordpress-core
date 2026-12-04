<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\PolicyAuthority;

final class PolicyEnforcement implements PolicyStage
{
    public function __construct(
        private readonly ResolvedActors $actors,
        private readonly PolicyAuthority $authority,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        $actor = $this->actors->actorFor($context);

        // Reached without an actor means authentication did not run: nothing is known about
        // the caller, so the answer is the same as for a caller who proved nothing.
        if ($actor === null) {
            return PipelineResponse::refusal('joos.unauthenticated');
        }

        if (PublicAccess::allows($context->capability)) {
            return null;
        }

        if (!$this->authority->permits($actor, $context->capability->requiredPolicy)) {
            return PipelineResponse::refusal('joos.forbidden');
        }

        return null;
    }
}
