<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;
use stdClass;

/**
 * Applies the capability's field policy to what the wrapped execution stage produced.
 * Fields only exist once the capability has run, which is after the policy stage, so the
 * policy stage gates the capability and this decorator gates its fields. Removing a field
 * is not an error: the response stays a success with fewer fields, in the shape it arrived in.
 *
 * A capability that declares no rule is passed through untouched. A capability that declares
 * one and answers with something the policy cannot read is refused instead, because passing
 * that body on would hand a protected field to a caller who may not see it.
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

        if ($response === null || $response->problemCode !== null) {
            return $response;
        }

        $policy = $context->capability->fieldPolicy;

        if ($policy->rules === []) {
            return $response;
        }

        $body = $response->body;

        // A declared rule that cannot be applied must not pass the body through: the field
        // it protects would reach a caller who may not see it, and nothing would say so. A
        // body the policy can read is a list of fields, which is an array or a plain object;
        // anything else is a capability whose output and whose field policy disagree.
        if (!is_array($body) && !$body instanceof stdClass) {
            return PipelineResponse::refusal('joos.internal');
        }

        // No recorded actor sees only what needs no policy, the same as an anonymous one.
        $actor = $this->actors->actorFor($context) ?? Actor::anonymous();
        $visible = [];

        foreach ((array) $body as $field => $value) {
            $requirement = $policy->requirementFor((string) $field);

            if ($requirement === null || $this->authority->permits($actor, $requirement)) {
                $visible[$field] = $value;
            }
        }

        return PipelineResponse::success(is_array($body) ? $visible : (object) $visible);
    }
}
