<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\PolicyAuthority;

/**
 * What the caller may do, asked of the system that owns the answer.
 *
 * A caller that presented a scoped token is asked twice: the token has to name the
 * capability being dispatched, and the account behind it has to hold the policy the
 * capability requires. The first is what the token was issued for and the second is what
 * the account may do, so a token narrows access and can never widen it.
 */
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

        // A token is asked about before the policy, and even for a public capability: a
        // caller holding a token for one operation presented it for that operation, and
        // nothing else it names is part of the bargain.
        if ($actor->scope !== null && !$actor->scope->allows($context->capability->key)) {
            return PipelineResponse::refusal('joos.token.out_of_scope');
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
