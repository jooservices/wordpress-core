<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * Applies the capability's field policy to what the wrapped execution stage produced.
 * Fields only exist once the capability has run, which is after the policy stage, so the
 * policy stage gates the capability and this decorator gates its fields. Removing a field
 * is not an error: the response stays a success with fewer fields.
 */
final class FieldPolicyExecution implements ExecutionStage
{
    public function __construct(
        private readonly ExecutionStage $inner,
        private readonly ResolvedActors $actors,
        private readonly PolicyAuthority $authority,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        $response = $this->inner->process($context);

        if ($response === null || $response->problemCode !== null || !is_array($response->body)) {
            return $response;
        }

        // No recorded actor sees only what needs no policy, the same as an anonymous one.
        $actor = $this->actors->actorFor($context) ?? Actor::anonymous();
        $visible = [];

        foreach ($response->body as $field => $value) {
            $requirement = $context->capability->fieldPolicy->requirementFor((string) $field);

            if ($requirement === null || $this->authority->permits($actor, $requirement)) {
                $visible[$field] = $value;
            }
        }

        return PipelineResponse::success($visible);
    }
}
