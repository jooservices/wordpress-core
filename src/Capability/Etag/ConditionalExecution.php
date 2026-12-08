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
 * A read answers with an ETag derived from the state it just produced. A write is judged
 * against the state it is about to change whenever the caller sent an If-Match, and is
 * required to carry one when its contract declares ConditionalWrite.
 *
 * The rule that matters most here is that a precondition is never passed over. A caller
 * that sends If-Match has told us it is writing on top of a version it has seen; a write
 * that ignored that header would answer success while overwriting somebody else's change,
 * and the caller would have no way to know. So a capability whose state Core cannot read
 * refuses such a request instead, and a capability that declares the guard without a
 * reader fails closed rather than writing unchecked.
 */
final readonly class ConditionalExecution implements ExecutionStage
{
    public function __construct(
        private ExecutionStage $execution,
        private ConditionalStateReaders $readers,
    ) {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        $ifMatch = self::presented($context->ifMatch);

        if ($context->capability->sideEffectClass === SideEffectClass::PURE) {
            return $this->read($context, $ifMatch);
        }

        return $this->write($context, $ifMatch);
    }

    /**
     * A read answers its own ETag, so an If-Match on it is judged against the answer
     * itself and needs no reader: a caller asking for a representation only if it is
     * still the one it holds gets either that representation or a conflict.
     */
    private function read(PipelineContext $context, ?string $ifMatch): PipelineResponse
    {
        $response = self::answered($this->execution->process($context), $context);

        if ($ifMatch === null || $response->problemCode !== null || $response->etag === $ifMatch) {
            return $response;
        }

        return PipelineResponse::refusal('joos.conflict');
    }

    /**
     * A write: required to carry If-Match when the contract says so, judged against the
     * current state whenever it carries one, and refused when it carries one Core cannot
     * evaluate.
     */
    private function write(PipelineContext $context, ?string $ifMatch): PipelineResponse
    {
        $reader = $this->readers->of($context->capability->key);
        $required = $context->capability->conditionalWrite !== null;

        if ($reader === null) {
            if ($ifMatch !== null) {
                return PipelineResponse::refusal('joos.precondition_unsupported');
            }

            // A contract that demands the guard with nothing to evaluate it is a fault of
            // the installation. Writing unchecked would honour neither the contract nor
            // the caller, so the dispatch stops here.
            return $required
                ? PipelineResponse::refusal('joos.internal')
                : self::answered($this->execution->process($context), $context);
        }

        if ($ifMatch === null) {
            return $required
                ? PipelineResponse::refusal('joos.etag.required')
                : self::answered($this->execution->process($context), $context);
        }

        if (Etag::fromState($reader->currentState($context->input)) !== $ifMatch) {
            return PipelineResponse::refusal('joos.conflict');
        }

        return self::answered($this->execution->process($context), $context);
    }

    /**
     * The validator the caller presented, or null when it presented none. An empty header
     * is nothing presented rather than a condition no state can meet.
     */
    private static function presented(?string $ifMatch): ?string
    {
        return $ifMatch === null || $ifMatch === '' ? null : $ifMatch;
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
