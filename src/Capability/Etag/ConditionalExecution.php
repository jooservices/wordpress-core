<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Etag;

use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * The two halves of a conditional request, wrapped around the execution stage rather than
 * sitting beside it.
 *
 * A read answers with an ETag derived from the state it just produced, and a write to a
 * capability that declares ConditionalWrite is refused before it runs unless the If-Match
 * it carries still names the state it is about to change. A write to a capability that
 * declares nothing passes straight through, so the guard costs nothing for the operations
 * that are not guarded.
 */
final readonly class ConditionalExecution implements ExecutionStage
{
    public function __construct(
        private ExecutionStage $execution,
        private ConditionalStateReader $reader,
    ) {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        if ($context->capability->conditionalWrite !== null) {
            return self::guarded($context, $this->execution, $this->reader);
        }

        return self::answered($this->execution->process($context), $context);
    }

    /**
     * A guarded write: the If-Match must be present and must still name the current
     * state, or the write does not happen and no part of it is stored.
     */
    private static function guarded(
        PipelineContext $context,
        ExecutionStage $execution,
        ConditionalStateReader $reader,
    ): PipelineResponse {
        $ifMatch = $context->ifMatch;

        if ($ifMatch === null || $ifMatch === '') {
            return PipelineResponse::refusal('joos.etag.required');
        }

        if (Etag::fromState($reader->currentState($context->input)) !== $ifMatch) {
            return PipelineResponse::refusal('joos.conflict');
        }

        return self::answered($execution->process($context), $context);
    }

    /**
     * The execution stage is the last one, so standing aside is not an answer: a chain
     * that produced nothing is a fault, and saying so here keeps it from being reported
     * as a success with an empty body. A read that answered also carries its ETag.
     */
    private static function answered(
        ?PipelineResponse $response,
        PipelineContext $context,
    ): PipelineResponse {
        if ($response === null) {
            return PipelineResponse::refusal('joos.internal');
        }

        if ($response->problemCode !== null || $context->capability->sideEffectClass !== SideEffectClass::PURE) {
            return $response;
        }

        return $response->withEtag(Etag::fromState($response->body));
    }
}
