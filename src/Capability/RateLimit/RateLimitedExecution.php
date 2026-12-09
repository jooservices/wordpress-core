<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\RateLimit;

use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;

/**
 * The limit a capability declares, enforced before the operation runs.
 *
 * WordPress offers nothing that stops an integration in a loop, and one caller looping
 * through Core is everyone else's outage. So a capability may declare how often one
 * caller may run it, and this is where that declaration becomes a refusal.
 *
 * The limit is per caller and per capability: one caller's loop must not refuse another
 * caller, and a limit on an expensive operation must not slow down a cheap one. It is the
 * outermost decorator of the execution stage, so a call that is over the limit reaches
 * neither the write, nor the idempotency record it would otherwise claim.
 */
final readonly class RateLimitedExecution implements ExecutionStage
{
    public function __construct(
        private ExecutionStage $execution,
        private RateLimitCounter $counter,
        private CallerUnderWay $caller,
    ) {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        $limit = $context->capability->rateLimit;

        if ($limit === null) {
            return self::answered($this->execution->process($context));
        }

        $decision = $this->counter->hit($this->bucket($context), $limit);

        if (!$decision->allowed) {
            // Nothing of the operation happens: the refusal carries no body, and the
            // caller is told how long the window it is in still has to run.
            return PipelineResponse::refusal('joos.rate_limited')->retryAfter($decision->retryAfterSeconds);
        }

        return self::answered($this->execution->process($context));
    }

    /**
     * What the calls are counted against: this caller and this capability. An
     * unauthenticated caller counts as one caller, which is the strictest honest
     * reading: Core cannot tell two of them apart.
     */
    private function bucket(PipelineContext $context): string
    {
        $actor = $this->caller->actor();

        return 'user:' . ($actor === null ? 0 : $actor->id) . '|' . $context->capability->key->toString();
    }

    private static function answered(?PipelineResponse $response): PipelineResponse
    {
        return $response ?? PipelineResponse::refusal('joos.internal');
    }
}
